<?php

declare(strict_types=1);

namespace Core\Routing;

use Closure;
use Core\Container\Container;
use Core\Exceptions\Http\NotFoundHttpException;
use Core\Http\Request;
use Core\Http\RequestHandlerInterface;
use Core\Http\Response;
use Core\Middleware\CorsMiddleware;
use Core\Middleware\HttpsOnlyMiddleware;
use Core\Middleware\MaintenanceModeMiddleware;
use Core\Middleware\MiddlewareInterface;
use Core\Middleware\MiddlewarePipeline;
use Core\Middleware\MiddlewareResolver;
use Core\Middleware\ThrottleMiddleware;
use InvalidArgumentException;

final class Router implements RequestHandlerInterface
{
    private const RESOURCE_ACTIONS = ['index', 'create', 'store', 'show', 'edit', 'update', 'destroy'];
    private const API_RESOURCE_ACTIONS = ['index', 'store', 'show', 'update', 'destroy'];

    private readonly RouteCollection $routes;

    private readonly UrlMatcher $matcher;

    public readonly UrlGenerator $urlGenerator;

    private readonly MiddlewareResolver $middlewareResolver;

    private readonly ActionInvokerInterface $invoker;

    /** @var list<MiddlewareInterface|Closure|string> Middleware appliqué à toutes les routes trouvées. */
    private array $globalMiddleware = [HttpsOnlyMiddleware::class, CorsMiddleware::class, ThrottleMiddleware::class, MaintenanceModeMiddleware::class];

    /** @var array<string, string> Motifs globaux par nom de paramètre (ex: 'id' => '[0-9]+'). */
    private array $patterns = [];

    private RouteGroup $currentGroup;

    public function __construct(
        private readonly Container $container,
        ?MiddlewareResolver $middlewareResolver = null,
        ?string $baseUrl = null,
        ?string $signingKey = null,
        ?ActionInvokerInterface $invoker = null,
    ) {
        $this->invoker = $invoker ?? new ContainerActionInvoker($container);
        $this->routes = new RouteCollection();
        $this->matcher = new UrlMatcher($this->routes);
        $this->urlGenerator = new UrlGenerator($this->routes, $baseUrl, $signingKey);
        $this->middlewareResolver = $middlewareResolver ?? new MiddlewareResolver();
        $this->currentGroup = new RouteGroup();
    }

    // ------------------------------------------------------------------
    // Déclaration de routes
    // ------------------------------------------------------------------

    public function get(string $uri, Closure|string|array $action): Route
    {
        return $this->addRoute('GET', $uri, $action);
    }

    public function post(string $uri, Closure|string|array $action): Route
    {
        return $this->addRoute('POST', $uri, $action);
    }

    public function put(string $uri, Closure|string|array $action): Route
    {
        return $this->addRoute('PUT', $uri, $action);
    }

    public function patch(string $uri, Closure|string|array $action): Route
    {
        return $this->addRoute('PATCH', $uri, $action);
    }

    public function delete(string $uri, Closure|string|array $action): Route
    {
        return $this->addRoute('DELETE', $uri, $action);
    }

    public function options(string $uri, Closure|string|array $action): Route
    {
        return $this->addRoute('OPTIONS', $uri, $action);
    }

    /**
     * Toutes les méthodes HTTP supportées.
     *
     * Priorité de matching (identique pour get(), post(), resource()…) : parmi les routes qui
     * correspondent, la plus spécifique gagne — segment littéral > "post-{id}" > {id}->where()
     * > {id} > {id?} > fourre-tout (".*") — quel que soit l'ordre de déclaration ; à spécificité
     * égale, la première déclarée l'emporte. Une route à domaine l'emporte sur la même forme sans domaine.
     */
    public function any(string $uri, Closure|string|array $action): Route
    {
        return $this->addRoute(Route::ALL_METHODS, $uri, $action);
    }

    /**
     * @param list<string> $methods
     */
    public function match(array $methods, string $uri, Closure|string|array $action): Route
    {
        return $this->addRoute($methods, $uri, $action);
    }

    /**
     * Groupe par méthode : déclare plusieurs routes d'un coup avec une même méthode HTTP.
     *
     *   $router->getGroup([
     *       '/users'    => [ConversationController::class, 'discoverUsers'],
     *       '/groups'   => [ConversationController::class, 'groups'],
     *       '/messages' => [ConversationController::class, 'messages'],
     *   ]);
     *
     * Le 2e argument accepte les attributs de groupe habituels (prefix, middleware, name, where…).
     * Retourne les routes indexées par URI déclarée, pour chaîner ->name() ou ->where() ensuite.
     *
     * @param array<string, Closure|string|array> $routes uri => action
     * @param array<string, mixed> $attributes
     * @return array<string, Route>
     */
    public function getGroup(array $routes, array $attributes = []): array
    {
        return $this->matchGroup(['GET'], $routes, $attributes);
    }

    /** @see getGroup() */
    public function postGroup(array $routes, array $attributes = []): array
    {
        return $this->matchGroup(['POST'], $routes, $attributes);
    }

    /** @see getGroup() */
    public function putGroup(array $routes, array $attributes = []): array
    {
        return $this->matchGroup(['PUT'], $routes, $attributes);
    }

    /** @see getGroup() */
    public function patchGroup(array $routes, array $attributes = []): array
    {
        return $this->matchGroup(['PATCH'], $routes, $attributes);
    }

    /** @see getGroup() */
    public function deleteGroup(array $routes, array $attributes = []): array
    {
        return $this->matchGroup(['DELETE'], $routes, $attributes);
    }

    /** @see getGroup() */
    public function optionsGroup(array $routes, array $attributes = []): array
    {
        return $this->matchGroup(['OPTIONS'], $routes, $attributes);
    }

    /** @see getGroup() */
    public function anyGroup(array $routes, array $attributes = []): array
    {
        return $this->matchGroup(Route::ALL_METHODS, $routes, $attributes);
    }

    /**
     * Groupe pour plusieurs méthodes à la fois (ex: ['PUT', 'PATCH']).
     *
     * @param list<string> $methods
     * @param array<string, Closure|string|array> $routes uri => action
     * @param array<string, mixed> $attributes
     * @return array<string, Route>
     */
    public function matchGroup(array $methods, array $routes, array $attributes = []): array
    {
        foreach (array_keys($routes) as $uri) {
            if (!is_string($uri)) {
                throw new InvalidArgumentException(
                    'Un groupe de méthode attend un tableau associatif "uri => action", une liste a été fournie.'
                );
            }
        }

        $created = [];

        $register = function () use ($methods, $routes, &$created): void {
            foreach ($routes as $uri => $action) {
                $created[$uri] = $this->addRoute($methods, $uri, $action);
            }
        };

        $attributes === [] ? $register() : $this->group($attributes, $register);

        return $created;
    }

    /**
     * Redirection déclarative, CACHABLE (aucune closure : la cible vit dans les métadonnées de la route).
     * La cible doit être un chemin local ("/x") ou une URL http(s) ; les retours à la ligne sont
     * refusés (injection d'entêtes). Les paramètres de $from peuvent être réutilisés dans $to :
     *
     *   $router->permanentRedirect('/blog/{slug}', '/articles/{slug}');
     *
     * @param bool $preserveQuery Recopie la query string de la requête sur la cible.
     */
    public function redirect(string $from, string $to, int $status = 302, bool $preserveQuery = true): Route
    {
        if (!in_array($status, [301, 302, 303, 307, 308], true)) {
            throw new InvalidArgumentException("Code de redirection invalide [{$status}].");
        }

        $local = str_starts_with($to, '/') && !str_starts_with($to, '//') && !str_contains($to, '\\');
        // Cible distante : l'autorité (hôte[:port]) doit être littérale. Aucun "{param}", "@" ni "\" :
        // sinon "/go/{host}" → "https://{host}" deviendrait une redirection ouverte.
        $remote = preg_match('#^https?://[^\s/{}@\\\\]+(?:[/?\#]|$)#i', $to) === 1;

        if ((!$local && !$remote) || preg_match('/[\x00-\x1F\x7F]/', $to) === 1) {
            throw new InvalidArgumentException("Cible de redirection non autorisée [{$to}].");
        }

        $action = [RedirectController::class, '__invoke'];

        // 307/308 préservent la méthode : on les accepte pour toutes les méthodes.
        $route = in_array($status, [307, 308], true) ? $this->any($from, $action) : $this->get($from, $action);

        return $route->meta('redirect', ['to' => $to, 'status' => $status, 'preserveQuery' => $preserveQuery]);
    }

    public function permanentRedirect(string $from, string $to): Route
    {
        return $this->redirect($from, $to, 301);
    }

    /**
     * Route de repli (404 personnalisée) pour tout chemin non reconnu. Dans un groupe
     * préfixé, elle ne s'applique qu'à ce préfixe (ex: 404 JSON sous /api).
     * Ne remplace jamais un 405 : seules les URL totalement inconnues y arrivent.
     */
    public function fallback(Closure|string|array $action): Route
    {
        $route = $this->makeRoute(Route::ALL_METHODS, '/{fallbackPath?}', $action)->where('fallbackPath', '.*');

        return $this->routes->addFallback($route);
    }

    /**
     * Routes REST complètes. Les noms pointés créent des ressources imbriquées :
     * resource('photos.comments', CommentController::class) →
     * /photos/{photo_id}/comments/{id}.
     *
     * Options : only, except, parameter (nom du dernier paramètre, défaut "id"),
     * where (contrainte du dernier paramètre), parameters (singulier des ressources parentes,
     * prioritaire sur l'inférence : ['analyses' => 'analysis']).
     *
     * @param array{only?: list<string>, except?: list<string>, parameter?: string, where?: string, parameters?: array<string, string>} $options
     * @return list<Route>
     */
    public function resource(string $name, string $controller, array $options = []): array
    {
        return $this->registerResource($name, $controller, $options, self::RESOURCE_ACTIONS);
    }

    /**
     * Comme resource() sans les écrans "create" et "edit".
     *
     * @param array{only?: list<string>, except?: list<string>, parameter?: string, where?: string} $options
     * @return list<Route>
     */
    public function apiResource(string $name, string $controller, array $options = []): array
    {
        return $this->registerResource($name, $controller, $options, self::API_RESOURCE_ACTIONS);
    }

    // ------------------------------------------------------------------
    // Groupement
    // ------------------------------------------------------------------

    /**
     * Regroupe des routes sous des attributs communs, avec héritage en cas d'imbrication.
     * Les attributs sont validés (voir RouteGroup) et l'état est restauré même si le
     * callback lève une exception.
     *
     * $router->group(['prefix' => '/admin', 'middleware' => ['auth'], 'name' => 'admin.'], function ($router) {
     *     $router->get('/users', ...)->name('users');       // nom final : admin.users
     * });
     * $router->group(['prefix' => 'api'], __DIR__ . '/routes/api.php');   // fichier de routes
     *
     * @param array<string, mixed>|RouteGroup $attributes
     * @param (Closure(Router): void)|string $routes Closure, ou chemin d'un fichier PHP de routes ($router y est disponible).
     *        Les parenthèses sont indispensables : sans elles, l'IDE lit « Closure(Router): (void|string) »
     *        et signale « Callable return type 'void' is incompatible. Expected 'string' ».
     */
    public function group(array|RouteGroup $attributes, Closure|string $routes): void
    {
        if (is_string($routes)) {
            if (!is_file($routes) || !is_readable($routes)) {
                throw new InvalidArgumentException("Fichier de routes introuvable ou illisible [{$routes}].");
            }

            $file = $routes;
            $routes = static function (Router $router) use ($file): void {
                require $file;
            };
        }

        $previous = $this->currentGroup;
        $this->currentGroup = $previous->merge($attributes instanceof RouteGroup ? $attributes : RouteGroup::fromArray($attributes));

        try {
            $routes($this);
        } finally {
            $this->currentGroup = $previous;
        }
    }

    public function prefix(string $prefix): RouteRegistrar
    {
        return (new RouteRegistrar($this))->prefix($prefix);
    }

    public function name(string $namePrefix): RouteRegistrar
    {
        return (new RouteRegistrar($this))->name($namePrefix);
    }

    public function domain(string $domain): RouteRegistrar
    {
        return (new RouteRegistrar($this))->domain($domain);
    }

    public function controller(string $controller): RouteRegistrar
    {
        return (new RouteRegistrar($this))->controller($controller);
    }

    /**
     * @param string|array<string, string> $param
     */
    public function where(string|array $param, ?string $regex = null): RouteRegistrar
    {
        return (new RouteRegistrar($this))->where($param, $regex);
    }

    /**
     * Démarre un groupe fluide : $router->middleware('auth')->prefix('/me')->group(...).
     * NB : cette méthode retournait auparavant $this et n'avait aucun effet sur le routage.
     * Pour un middleware global, utiliser pushGlobalMiddleware().
     *
     * @param MiddlewareInterface|Closure|string|array<MiddlewareInterface|Closure|string> $middleware
     */
    public function middleware(MiddlewareInterface|Closure|string|array $middleware): RouteRegistrar
    {
        return (new RouteRegistrar($this))->middleware($middleware);
    }

    public function csrfMiddleware(): RouteRegistrar
    {
        return $this->middleware(\Core\Middleware\CsrfMiddleware::class);
    }

    /**
     * @param string|list<string> $middleware
     */
    public function withoutMiddleware(string|array $middleware): RouteRegistrar
    {
        return (new RouteRegistrar($this))->withoutMiddleware($middleware);
    }

    /**
     * Motif global : tout paramètre portant ce nom est contraint, dans toutes les routes
     * déclarées APRÈS cet appel (ex: $router->pattern('id', '[0-9]+')).
     */
    public function pattern(string $param, string $regex): static
    {
        $this->patterns[$param] = $regex;

        return $this;
    }

    // ------------------------------------------------------------------
    // Middleware
    // ------------------------------------------------------------------

    public function pushGlobalMiddleware(MiddlewareInterface|Closure|string ...$middleware): static
    {
        foreach ($middleware as $item) {
            if (is_string($item) && in_array($item, $this->globalMiddleware, true)) {
                continue;
            }

            $this->globalMiddleware[] = $item;
        }

        return $this;
    }

    public function prependGlobalMiddleware(MiddlewareInterface|Closure|string ...$middleware): static
    {
        $prepended = [];
        foreach ($middleware as $item) {
            if (is_string($item)
                && (in_array($item, $this->globalMiddleware, true) || in_array($item, $prepended, true))) {
                continue;
            }

            $prepended[] = $item;
        }

        $this->globalMiddleware = [...$prepended, ...$this->globalMiddleware];

        return $this;
    }

    /**
     * @return list<MiddlewareInterface|Closure|string>
     */
    public function getGlobalMiddleware(): array
    {
        return $this->globalMiddleware;
    }

    /**
     * @return list<MiddlewareInterface|Closure|string>
     */
    public function getMiddleware(): array
    {
        return $this->globalMiddleware;
    }

    /**
     * Déclare un alias court réutilisable dans Route::middleware() ou dans un group().
     */
    public function aliasMiddleware(string $alias, string $class): static
    {
        $this->middlewareResolver->alias($alias, $class);

        return $this;
    }

    /**
     * Déclare un groupe nommé de middleware (peut lui-même contenir des alias).
     */
    public function middlewareGroup(string $name, array $middleware): static
    {
        $this->middlewareResolver->group($name, $middleware);

        return $this;
    }

    // ------------------------------------------------------------------
    // Accès / vérification
    // ------------------------------------------------------------------

    public function getRoutes(): RouteCollection
    {
        return $this->routes;
    }

    /**
     * Raccourci de génération d'URL par nom.
     *
     * @param array<string, mixed> $parameters
     */
    public function route(string $name, array $parameters = [], bool $absolute = false): string
    {
        return $this->urlGenerator->generate($name, $parameters, $absolute);
    }

    // ------------------------------------------------------------------
    // Cache de routes
    // ------------------------------------------------------------------

    /**
     * Écrit toutes les routes (regex compilées incluses) dans un fichier PHP.
     * Toutes les actions doivent être de la forme [Classe::class, 'methode'] ou 'Classe@methode',
     * et les middlewares des chaînes : les closures ne sont pas cachables.
     *
     * @throws \LogicException Routes non cachables ou noms dupliqués (liste détaillée).
     */
    public function cacheRoutes(string $path): void
    {
        // On ne fige jamais un jeu de routes contenant des doublons ou des routes masquées.
        $this->assertValid();

        RouteCache::dump($this->routes, $path);
    }

    /**
     * Charge les routes depuis le cache. Retourne false s'il est absent ou obsolète
     * (version de format différente) : l'appelant déclare alors ses routes normalement.
     *
     *   if (!$router->loadCachedRoutes($cacheFile)) {
     *       require __DIR__ . '/routes/web.php';
     *   }
     *
     * @throws \LogicException Si des routes sont déjà enregistrées.
     */
    public function loadCachedRoutes(string $path): bool
    {
        if (count($this->routes) > 0 || $this->routes->getFallbacks() !== []) {
            throw new \LogicException('Impossible de charger le cache : des routes sont déjà enregistrées.');
        }

        $data = RouteCache::load($path);

        if ($data === null) {
            return false;
        }

        foreach ($data['routes'] as $route) {
            $this->routes->add($route);
        }

        if ($data['sorted']) {
            $this->routes->markSorted();
        }

        foreach ($data['fallbacks'] as $route) {
            $this->routes->addFallback($route);
        }

        return true;
    }

    public function clearRouteCache(string $path): bool
    {
        return RouteCache::clear($path);
    }

    /**
     * À appeler une fois les routes déclarées (boot, ou avant un éventuel cache).
     *
     * @throws \LogicException Noms de routes dupliqués, doublons d'URI ou routes statiques masquées.
     */
    public function assertValid(): void
    {
        $this->routes->assertUniqueNames();
        $this->routes->assertNoConflicts();
    }

    // ------------------------------------------------------------------
    // Dispatch
    // ------------------------------------------------------------------

    /**
     * @throws NotFoundHttpException|MethodNotAllowedException
     */
    public function handle(Request $request): Response
    {
        $method = strtoupper($request->getMethod());

        try {
            $matched = $this->matcher->match($method, $request->getPathInfo(), $request->getHost());
        } catch (MethodNotAllowedException|NotFoundHttpException $e) {
            return $this->handleMatchFailure($request, $method, $e);
        }

        foreach ($matched->parameters as $name => $value) {
            $request->attributes->set($name, $value);
        }

        $request->attributes->set('_route', $matched->route->getName());
        // Expose la Route elle-même : sans cela, Route::meta() (permissions, version d'API…)
        // est illisible depuis un middleware.
        $request->attributes->set('_route_instance', $matched->route);

        return $this->through(
            $request,
            $this->gatherMiddleware($matched->route),
            function (Request $request) use ($matched): Response {
                $redirect = $matched->route->getMeta('redirect');

                if (is_array($redirect)) {
                    return $this->redirectResponse($request, $redirect, $matched->parameters);
                }

                return $this->toResponse(
                    $this->invoker->invoke($matched->route->getAction(), $matched->parameters)
                );
            }
        );
    }

    /**
     * Convertit le retour d'une action en Response. Un tableau ou un JsonSerializable devient du JSON
     * (avant : « Array » + notice PHP) ; un type non supporté échoue explicitement au lieu d'être casté.
     */
    private function toResponse(mixed $result): Response
    {
        if ($result instanceof Response) {
            return $result;
        }

        if ($result === null) {
            return new Response('');
        }

        if (is_scalar($result) || $result instanceof \Stringable) {
            return new Response((string) $result);
        }

        if (is_array($result) || $result instanceof \JsonSerializable) {
            return Response::json($result);
        }

        throw new \LogicException(sprintf(
            "Une action de route a retourné une valeur non supportée (%s) : attendu Response, chaîne, tableau ou null.",
            get_debug_type($result)
        ));
    }

    /**
     * 404 / 405 : la requête traverse quand même les middlewares GLOBAUX (HTTPS, throttle,
     * maintenance, CORS…) avant que l'exception ne remonte. Sans cela, un scan de chemins
     * inconnus échappait au throttle et le mode maintenance / la redirection HTTPS ne s'appliquaient pas.
     * OPTIONS sur un chemin existant répond 204 + Allow (préflight CORS).
     */
    private function handleMatchFailure(Request $request, string $method, MethodNotAllowedException|NotFoundHttpException $e): Response
    {
        $destination = static fn (Request $request): Response => throw $e;

        if ($e instanceof MethodNotAllowedException && $method === 'OPTIONS') {
            $allow = implode(', ', array_values(array_unique([...$e->getAllowedMethods(), 'OPTIONS'])));
            $destination = static fn (Request $request): Response => new Response('', 204, ['Allow' => $allow]);
        }

        return $this->through($request, $this->globalMiddleware, $destination);
    }

    /**
     * @param array{to: string, status: int, preserveQuery?: bool} $redirect
     * @param array<string, string> $parameters
     */
    private function redirectResponse(Request $request, array $redirect, array $parameters): Response
    {
        $target = (string) preg_replace_callback(
            '#\{([a-zA-Z_]\w*)\??\}#',
            static fn (array $m): string => implode('/', array_map('rawurlencode', explode('/', $parameters[$m[1]] ?? ''))),
            $redirect['to']
        );

        // Un paramètre valant "/evil.com" ne doit pas transformer "/{x}" en "//evil.com" (open redirect).
        if (str_starts_with($redirect['to'], '/')) {
            $target = '/' . ltrim($target, '/');
        }

        $query = $request->getQueryString();

        if (($redirect['preserveQuery'] ?? true) && $query !== null && $query !== '') {
            $query = (string) preg_replace('/[\x00-\x20\x7F]/', '', $query);
            $target .= (str_contains($target, '?') ? '&' : '?') . $query;
        }

        return new Response('', $redirect['status'], ['Location' => $target]);
    }

    /**
     * @param list<MiddlewareInterface|Closure|string> $middleware
     * @param Closure(Request): Response $destination
     */
    private function through(Request $request, array $middleware, Closure $destination): Response
    {
        return (new MiddlewarePipeline($this->container))
            ->send($request)
            ->through($this->middlewareResolver->resolve($middleware))
            ->then($destination);
    }

    /**
     * Global + route, sans doublons, moins les exclusions déclarées (withoutMiddleware).
     * Les exclusions comparent la chaîne exacte (alias ou FQCN) : pour retirer
     * ThrottleMiddleware::class, il faut passer ThrottleMiddleware::class.
     *
     * @return list<MiddlewareInterface|Closure|string>
     */
    private function gatherMiddleware(Route $route): array
    {
        $excluded = $route->getExcludedMiddleware();
        $seen = [];
        $result = [];

        foreach ([...$this->globalMiddleware, ...$route->getMiddleware()] as $item) {
            if (is_string($item)) {
                if (isset($seen[$item]) || in_array($item, $excluded, true)) {
                    continue;
                }

                $seen[$item] = true;
            }

            $result[] = $item;
        }

        return $result;
    }

    // ------------------------------------------------------------------
    // Interne
    // ------------------------------------------------------------------

    /**
     * @param string|list<string> $methods
     */
    private function addRoute(string|array $methods, string $uri, Closure|string|array $action): Route
    {
        return $this->routes->add($this->makeRoute($methods, $uri, $action));
    }

    /**
     * @param string|list<string> $methods
     */
    private function makeRoute(string|array $methods, string $uri, Closure|string|array $action): Route
    {
        $group = $this->currentGroup;

        $route = new Route(
            $methods,
            $this->normalizeUri($group->prefix . '/' . $uri),
            $group->resolveAction($action),
            $group->domain,
        );

        // Ordre de priorité des contraintes : motifs globaux < groupe < ->where() explicite de la route.
        $route->prefixName($group->namePrefix)
            ->inheritConstraints([...$this->patterns, ...$group->wheres]);

        if ($group->defaults !== []) {
            $route->defaults($group->defaults);
        }

        if ($group->middleware !== []) {
            $route->middleware($group->middleware);
        }

        if ($group->withoutMiddleware !== []) {
            $route->withoutMiddleware($group->withoutMiddleware);
        }

        return $route;
    }

    private function normalizeUri(string $uri): string
    {
        return '/' . trim((string) preg_replace('#/{2,}#', '/', $uri), '/');
    }

    /**
     * @param array<string, mixed> $options
     * @param list<string> $defaultActions
     * @return list<Route>
     */
    private function registerResource(string $name, string $controller, array $options, array $defaultActions): array
    {
        if (preg_match('/^[A-Za-z0-9_-]+(\.[A-Za-z0-9_-]+)*$/', $name) !== 1) {
            throw new InvalidArgumentException("Nom de ressource invalide [{$name}].");
        }

        $only = $options['only'] ?? $defaultActions;
        $except = $options['except'] ?? [];

        $unknown = array_diff([...$only, ...$except], self::RESOURCE_ACTIONS);

        if ($unknown !== []) {
            throw new InvalidArgumentException('Action(s) de ressource inconnue(s) : ' . implode(', ', $unknown) . '.');
        }

        $segments = explode('.', $name);
        $last = array_pop($segments);
        $base = '';

        foreach ($segments as $segment) {
            $singular = $options['parameters'][$segment] ?? $this->singular($segment);
            $base .= '/' . $segment . '/{' . str_replace('-', '_', (string) $singular) . '_id}';
        }

        $base .= '/' . $last;
        $param = (string) ($options['parameter'] ?? 'id');
        $member = $base . '/{' . $param . '}';

        $definitions = [
            'index' => [['GET'], $base],
            'create' => [['GET'], $base . '/create'],
            'store' => [['POST'], $base],
            'show' => [['GET'], $member],
            'edit' => [['GET'], $member . '/edit'],
            'update' => [['PUT', 'PATCH'], $member],
            'destroy' => [['DELETE'], $member],
        ];

        $selected = array_diff(array_intersect($defaultActions, $only), $except);
        $routes = [];

        // "/photos/create" l'emporte sur "/photos/{id}" par spécificité, quel que soit l'ordre.
        foreach ($selected as $action) {
            [$methods, $uri] = $definitions[$action];

            $route = $this->addRoute($methods, $uri, [$controller, $action])->name($name . '.' . $action);

            if (isset($options['where']) && str_contains($uri, '{' . $param . '}')) {
                $route->where($param, (string) $options['where']);
            }

            $routes[] = $route;
        }

        return $routes;
    }

    private function singular(string $word): string
    {
        // Mots invariables ou irréguliers courants : l'inflexion naïve donnerait "new_id", "statu_id"…
        $irregular = ['news' => 'news', 'status' => 'status', 'bus' => 'bus', 'analysis' => 'analysis',
            'series' => 'series', 'species' => 'species', 'people' => 'person', 'children' => 'child',
            'men' => 'man', 'women' => 'woman', 'media' => 'medium'];

        if (isset($irregular[$word])) {
            return $irregular[$word];
        }

        return match (true) {
            str_ends_with($word, 'ies') => substr($word, 0, -3) . 'y',
            str_ends_with($word, 's') && !str_ends_with($word, 'ss') => substr($word, 0, -1),
            default => $word,
        };
    }
}