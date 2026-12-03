<?php

declare(strict_types=1);

namespace Core\Routing;

use Closure;
use Core\Middleware\MiddlewareInterface;
use InvalidArgumentException;
use LogicException;

/**
 * Constructeur fluide d'attributs de groupe :
 *
 *   $router->prefix('/admin')->name('admin.')->middleware('auth')->group(function ($r) { ... });
 *   $router->controller(PostController::class)->prefix('/posts')->group(fn ($r) => $r->get('/', 'index'));
 *   $router->prefix('/api')->get('/ping', fn () => 'pong');   // une seule route
 */
final class RouteRegistrar
{
    /** @var array<string, mixed> */
    private array $attributes = [];

    public function __construct(private readonly Router $router)
    {
    }

    public function prefix(string $prefix): static
    {
        $this->attributes['prefix'] = $prefix;

        return $this;
    }

    /** Préfixe de nom appliqué aux routes nommées du groupe (ex: "admin."). */
    public function name(string $prefix): static
    {
        $this->attributes['name'] = $prefix;

        return $this;
    }

    public function domain(string $domain): static
    {
        $this->attributes['domain'] = $domain;

        return $this;
    }

    /**
     * @param MiddlewareInterface|Closure|string|array<MiddlewareInterface|Closure|string> $middleware
     */
    public function middleware(MiddlewareInterface|Closure|string|array $middleware): static
    {
        $this->attributes['middleware'] = [
            ...($this->attributes['middleware'] ?? []),
            ...(is_array($middleware) ? $middleware : [$middleware]),
        ];

        return $this;
    }

    /**
     * @param string|list<string> $middleware
     */
    public function withoutMiddleware(string|array $middleware): static
    {
        $this->attributes['withoutMiddleware'] = [
            ...($this->attributes['withoutMiddleware'] ?? []),
            ...(is_array($middleware) ? $middleware : [$middleware]),
        ];

        return $this;
    }

    /**
     * Trois formes :
     *   where('id', '[0-9]+')
     *   where(['id' => '[0-9]+', 'slug' => '[a-z-]+'])
     *   where(['channel', 'motif'], '[a-zA-Z]+')     // liste de noms + une regex commune
     *
     * @param string|array<int|string, string> $param
     */
    public function where(string|array $param, ?string $regex = null): static
    {
        if (is_string($param)) {
            if ($regex === null) {
                throw new InvalidArgumentException('where() requiert une expression régulière.');
            }

            $param = [$param => $regex];
        } elseif ($regex !== null && array_is_list($param)) {
            // Avant : la liste devenait [0 => 'channel', 1 => 'motif'] et la regex était ignorée en silence.
            $param = array_fill_keys($param, $regex);
        }

        $this->attributes['where'] = [...($this->attributes['where'] ?? []), ...$param];

        return $this;
    }

    /**
     * @param array<string, scalar> $defaults
     */
    public function defaults(array $defaults): static
    {
        $this->attributes['defaults'] = [...($this->attributes['defaults'] ?? []), ...$defaults];

        return $this;
    }

    public function controller(string $controller): static
    {
        $this->attributes['controller'] = $controller;

        return $this;
    }

    /**
     * @param (Closure(Router): void)|string $routes Closure, ou chemin d'un fichier de routes à inclure.
     */
    public function group(Closure|string $routes): void
    {
        $this->router->group($this->attributes, $routes);
    }

    public function get(string $uri, Closure|string|array $action): Route
    {
        return $this->register('get', $uri, $action);
    }

    public function post(string $uri, Closure|string|array $action): Route
    {
        return $this->register('post', $uri, $action);
    }

    public function put(string $uri, Closure|string|array $action): Route
    {
        return $this->register('put', $uri, $action);
    }

    public function patch(string $uri, Closure|string|array $action): Route
    {
        return $this->register('patch', $uri, $action);
    }

    public function delete(string $uri, Closure|string|array $action): Route
    {
        return $this->register('delete', $uri, $action);
    }

    public function options(string $uri, Closure|string|array $action): Route
    {
        return $this->register('options', $uri, $action);
    }

    public function any(string $uri, Closure|string|array $action): Route
    {
        return $this->register('any', $uri, $action);
    }

    /**
     * @param list<string> $methods
     */
    public function match(array $methods, string $uri, Closure|string|array $action): Route
    {
        return $this->register('match', $methods, $uri, $action);
    }

    public function redirect(string $from, string $to, int $status = 302, bool $preserveQuery = true): Route
    {
        return $this->register('redirect', $from, $to, $status, $preserveQuery);
    }

    public function permanentRedirect(string $from, string $to): Route
    {
        return $this->register('permanentRedirect', $from, $to);
    }

    /** 404 personnalisée limitée au préfixe du registrar (ex: ->prefix('/api')->fallback(...)). */
    public function fallback(Closure|string|array $action): Route
    {
        return $this->register('fallback', $action);
    }

    /**
     * Groupes par méthode avec les attributs du registrar (prefix, controller, middleware…) :
     *
     *   $router->controller(ConversationController::class)->prefix('/chat')->getGroup([
     *       '/users' => 'discoverUsers', '/groups' => 'groups', '/messages' => 'messages',
     *   ]);
     *
     * @param array<string, Closure|string|array> $routes uri => action
     * @return array<string, Route>
     */
    public function getGroup(array $routes): array
    {
        return $this->methodGroup(['GET'], $routes);
    }

    /** @see getGroup() */
    public function postGroup(array $routes): array
    {
        return $this->methodGroup(['POST'], $routes);
    }

    /** @see getGroup() */
    public function putGroup(array $routes): array
    {
        return $this->methodGroup(['PUT'], $routes);
    }

    /** @see getGroup() */
    public function patchGroup(array $routes): array
    {
        return $this->methodGroup(['PATCH'], $routes);
    }

    /** @see getGroup() */
    public function deleteGroup(array $routes): array
    {
        return $this->methodGroup(['DELETE'], $routes);
    }

    /** @see getGroup() */
    public function anyGroup(array $routes): array
    {
        return $this->methodGroup(Route::ALL_METHODS, $routes);
    }

    /**
     * @param list<string> $methods
     * @param array<string, Closure|string|array> $routes
     * @return array<string, Route>
     */
    public function matchGroup(array $methods, array $routes): array
    {
        return $this->methodGroup($methods, $routes);
    }

    /**
     * @param list<string> $methods
     * @param array<string, Closure|string|array> $routes
     * @return array<string, Route>
     */
    private function methodGroup(array $methods, array $routes): array
    {
        $created = [];

        $this->router->group($this->attributes, static function (Router $router) use ($methods, $routes, &$created): void {
            $created = $router->matchGroup($methods, $routes);
        });

        return $created;
    }

    /**
     * @param array<string, mixed> $options Voir Router::resource().
     * @return list<Route>
     */
    public function resource(string $name, string $controller, array $options = []): array
    {
        $routes = [];
        $this->router->group($this->attributes, function (Router $router) use ($name, $controller, $options, &$routes): void {
            $routes = $router->resource($name, $controller, $options);
        });

        return $routes;
    }

    /**
     * @param array<string, mixed> $options
     * @return list<Route>
     */
    public function apiResource(string $name, string $controller, array $options = []): array
    {
        $routes = [];
        $this->router->group($this->attributes, function (Router $router) use ($name, $controller, $options, &$routes): void {
            $routes = $router->apiResource($name, $controller, $options);
        });

        return $routes;
    }

    private function register(string $method, mixed ...$arguments): Route
    {
        $route = null;

        $this->router->group($this->attributes, static function (Router $router) use ($method, $arguments, &$route): void {
            $route = $router->{$method}(...$arguments);
        });

        return $route ?? throw new LogicException("Le Router n'a retourné aucune route pour [{$method}].");
    }
}