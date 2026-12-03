<?php

declare(strict_types=1);

namespace Core\Routing;

use Closure;
use Core\Middleware\MiddlewareInterface;
use InvalidArgumentException;
use ReflectionClass;

final class Route
{
    public const ALL_METHODS = ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'];

    /** @internal Poids de spécificité d'un segment (voir getSpecificity()). */
    public const W_END = 6;
    /** @internal */
    public const W_LITERAL = 5;
    /** @internal */
    public const W_MIXED = 4;
    /** @internal */
    public const W_CONSTRAINED = 3;
    /** @internal */
    public const W_PARAM = 2;
    /** @internal */
    public const W_OPTIONAL = 1;
    /** @internal */
    public const W_CATCHALL = 0;

    private const PATH_CONSTRAINT = '[^/]+';
    private const HOST_CONSTRAINT = '[^.]+';

    /** @var list<string> */
    private array $methods;

    /** @var list<string> */
    private array $paramNames = [];

    /** @var list<string> */
    private array $hostParamNames = [];

    private string $regex;

    private ?string $hostRegex = null;

    /** @var array<string, string> nom de paramètre => contrainte regex */
    private array $wheres = [];

    /** @var array<string, string> valeurs par défaut des paramètres absents */
    private array $defaults = [];

    /** @var list<MiddlewareInterface|Closure|string> */
    private array $middleware = [];

    /** @var list<string> middleware (alias ou FQCN) à retirer pour cette route */
    private array $excludedMiddleware = [];

    /** @var array<string, mixed> */
    private array $meta = [];

    private ?string $name = null;

    private string $namePrefix = '';

    private ?string $domain;

    /**
     * @param string|list<string> $methods Une ou plusieurs méthodes HTTP.
     * @param ?string $domain Motif d'hôte optionnel, ex: "{tenant}.example.com".
     */
    public function __construct(
        string|array $methods,
        private readonly string $uri,
        private readonly Closure|string|array $action,
        ?string $domain = null,
    ) {
        $this->methods = self::normalizeMethods($methods);
        $this->domain = $domain !== null ? strtolower($domain) : null;
        $this->compile();
    }

    /** Première méthode (compatibilité avec l'ancienne API à méthode unique). */
    public function getMethod(): string
    {
        return $this->methods[0];
    }

    /**
     * @return list<string>
     */
    public function getMethods(): array
    {
        return $this->methods;
    }

    public function getUri(): string
    {
        return $this->uri;
    }

    public function getDomain(): ?string
    {
        return $this->domain;
    }

    public function getAction(): Closure|string|array
    {
        return $this->action;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    /**
     * Nomme la route. Le préfixe de nom hérité du groupe (ex: "admin.") est appliqué automatiquement.
     */
    public function name(string $name): static
    {
        if ($name === '') {
            throw new InvalidArgumentException('Le nom de route ne peut pas être vide.');
        }

        $this->name = $this->namePrefix . $name;

        return $this;
    }

    /** @internal Utilisé par le Router pour propager le préfixe de nom d'un groupe. */
    public function prefixName(string $prefix): static
    {
        $this->namePrefix = $prefix;

        return $this;
    }

    /**
     * Contraint un ou plusieurs paramètres par expression régulière.
     *
     *   ->where('id', '\d+')
     *   ->where(['id' => '\d+', 'slug' => '[a-z-]+'])
     *
     * @param string|array<string, string> $param
     *
     * @throws InvalidArgumentException Contrainte contenant '#', invalide, ou risquant un backtracking catastrophique.
     */
    public function where(string|array $param, ?string $regex = null): static
    {
        if (is_array($param)) {
            // where(['a', 'b'], '[0-9]+') : liste de noms + regex commune.
            $constraints = ($regex !== null && array_is_list($param)) ? array_fill_keys($param, $regex) : $param;
        } elseif ($regex === null) {
            throw new InvalidArgumentException('where() requiert une expression régulière.');
        } else {
            $constraints = [$param => $regex];
        }

        $normalized = [];

        foreach ($constraints as $name => $constraint) {
            if (!is_string($name) || !is_string($constraint)) {
                throw new InvalidArgumentException(
                    "where() attend des paires 'paramètre' => 'regex' (clé ou valeur invalide : [{$name}])."
                );
            }

            $this->assertSafeConstraint($name, $constraint);
            $normalized[(string) $name] = (string) $constraint;
        }

        $previous = $this->wheres;
        $this->wheres = [...$this->wheres, ...$normalized];

        try {
            $this->compile();
        } catch (InvalidArgumentException $e) {
            // Rollback : une route ne doit jamais rester dans un état non compilable.
            $this->wheres = $previous;
            $this->compile();

            throw $e;
        }

        return $this;
    }

    public function whereNumber(string ...$params): static
    {
        return $this->where(array_fill_keys($params, '[0-9]+'));
    }

    public function whereAlpha(string ...$params): static
    {
        return $this->where(array_fill_keys($params, '[a-zA-Z]+'));
    }

    public function whereAlphaNumeric(string ...$params): static
    {
        return $this->where(array_fill_keys($params, '[a-zA-Z0-9]+'));
    }

    public function whereSlug(string ...$params): static
    {
        return $this->where(array_fill_keys($params, '[a-z0-9]+(?:-[a-z0-9]+)*'));
    }

    public function whereUuid(string ...$params): static
    {
        return $this->where(array_fill_keys(
            $params,
            '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}'
        ));
    }

    /**
     * Restreint un paramètre à une liste fermée de valeurs (ex: locales, statuts).
     *
     * @param list<string|int> $values
     */
    public function whereIn(string $param, array $values): static
    {
        if ($values === []) {
            throw new InvalidArgumentException("whereIn() sur [{$param}] requiert au moins une valeur.");
        }

        return $this->where(
            $param,
            implode('|', array_map(static fn (string|int $v): string => preg_quote((string) $v, '#'), $values))
        );
    }

    /**
     * Valeurs par défaut injectées quand un paramètre optionnel est absent.
     *
     * @param array<string, scalar> $defaults
     */
    public function defaults(array $defaults): static
    {
        foreach ($defaults as $key => $value) {
            $this->defaults[(string) $key] = (string) $value;
        }

        return $this;
    }

    /**
     * @param MiddlewareInterface|Closure|string|array<MiddlewareInterface|Closure|string> $middleware
     */
    public function middleware(MiddlewareInterface|Closure|string|array $middleware): static
    {
        foreach (is_array($middleware) ? $middleware : [$middleware] as $item) {
            if (is_string($item) && in_array($item, $this->middleware, true)) {
                continue; // dédoublonnage : pas deux fois le même middleware
            }

            $this->middleware[] = $item;
        }

        return $this;
    }

    /**
     * Retire un middleware hérité (global ou de groupe), ex: webhook sans throttle.
     * La comparaison se fait sur la chaîne exacte (alias ou FQCN) déclarée.
     *
     * @param string|list<string> $middleware
     */
    public function withoutMiddleware(string|array $middleware): static
    {
        $this->excludedMiddleware = array_values(array_unique([
            ...$this->excludedMiddleware,
            ...(is_array($middleware) ? $middleware : [$middleware]),
        ]));

        return $this;
    }

    /**
     * @return list<MiddlewareInterface|Closure|string>
     */
    public function getMiddleware(): array
    {
        return $this->middleware;
    }

    /**
     * @return list<string>
     */
    public function getExcludedMiddleware(): array
    {
        return $this->excludedMiddleware;
    }

    /**
     * Métadonnées libres (permission requise, version d'API, etc.) lisibles par les middlewares.
     *
     *   ->meta('permission', 'posts.edit')   ou   ->meta(['permission' => 'posts.edit'])
     *
     * @param string|array<string, mixed> $key
     */
    public function meta(string|array $key, mixed $value = null): static
    {
        $this->meta = is_array($key) ? [...$this->meta, ...$key] : [...$this->meta, $key => $value];

        return $this;
    }

    public function getMeta(?string $key = null, mixed $default = null): mixed
    {
        return $key === null ? $this->meta : ($this->meta[$key] ?? $default);
    }

    /**
     * Applique des contraintes héritées (groupe, motifs globaux) uniquement pour
     * les paramètres réellement présents dans cette route.
     *
     * @param array<string, string> $constraints
     */
    public function inheritConstraints(array $constraints): static
    {
        $relevant = array_intersect_key($constraints, array_flip([...$this->paramNames, ...$this->hostParamNames]));

        return $relevant === [] ? $this : $this->where($relevant);
    }

    /**
     * @return list<string>
     */
    public function getParamNames(): array
    {
        return $this->paramNames;
    }

    /**
     * @return list<string>
     */
    public function getHostParamNames(): array
    {
        return $this->hostParamNames;
    }

    /** Contrainte effective d'un paramètre (utilisée aussi par l'UrlGenerator). */
    public function getConstraint(string $param): string
    {
        return $this->wheres[$param]
            ?? (in_array($param, $this->hostParamNames, true) ? self::HOST_CONSTRAINT : self::PATH_CONSTRAINT);
    }

    /**
     * Premier segment littéral du chemin, ou null s'il est dynamique.
     * Sert d'index au RouteCollection pour éviter un balayage linéaire.
     */
    public function getFirstSegment(): ?string
    {
        $segment = explode('/', ltrim($this->uri, '/'), 2)[0];

        return ($segment === '' || str_contains($segment, '{')) ? null : $segment;
    }

    /**
     * Clé de spécificité : [drapeauDomaine, poids(segment 1), poids(segment 2), …].
     * Comparée lexicographiquement, la valeur la plus haute gagne ; un segment absent vaut W_END.
     * Calculée à la demande (->where() est appelé après l'ajout à la collection).
     *
     * @return list<int>
     */
    public function getSpecificity(): array
    {
        $key = [$this->domain !== null ? 1 : 0];

        foreach (explode('/', trim($this->uri, '/')) as $segment) {
            if ($segment !== '') {
                $key[] = $this->segmentWeight($segment);
            }
        }

        return $key;
    }

    private function segmentWeight(string $segment): int
    {
        if (!str_contains($segment, '{')) {
            return self::W_LITERAL;
        }

        if (preg_match('/^\{([a-zA-Z_]\w*)(\?)?\}$/', $segment, $m) !== 1) {
            return self::W_MIXED;
        }

        // Test empirique : la contrainte accepte-t-elle un "/" (fourre-tout) ?
        if (@preg_match('#^(?:' . $this->getConstraint($m[1]) . ')$#D', 'a/b') === 1) {
            return self::W_CATCHALL;
        }

        if (($m[2] ?? '') === '?') {
            return self::W_OPTIONAL;
        }

        return isset($this->wheres[$m[1]]) ? self::W_CONSTRAINED : self::W_PARAM;
    }

    /**
     * Teste un chemin (et un hôte déjà normalisé) contre la route.
     *
     * @return array<string, string>|null Paramètres capturés (défauts inclus), sinon null.
     */
    public function matches(string $path, ?string $host = null): ?array
    {
        $params = [];

        if ($this->hostRegex !== null) {
            if ($host === null || $this->run($this->hostRegex, $host, $hostMatches) !== 1) {
                return null;
            }

            $params = self::extract($hostMatches, $this->hostParamNames);
        }

        if ($this->run($this->regex, $path, $matches) !== 1) {
            return null;
        }

        // Les paramètres de chemin sont décodés (%20, %C3%A9…) : UrlGenerator les encode, le routeur
        // doit être son inverse. UrlMatcher a déjà rejeté %00, UTF-8 invalide et segments ".." encodés.
        return [...$this->defaults, ...$params, ...self::extract($matches, $this->paramNames, decode: true)];
    }

    /**
     * Raisons pour lesquelles cette route ne peut pas être exportée dans le cache.
     * Les closures et les objets ne sont pas sérialisables en fichier PHP statique.
     *
     * @return list<string>
     */
    public function getCacheProblems(): array
    {
        $label = implode('|', $this->methods) . ' ' . $this->uri;
        $problems = [];

        if ($this->action instanceof Closure) {
            $problems[] = "[{$label}] l'action est une closure (utilisez [Controller::class, 'methode']).";
        } elseif (
            is_array($this->action)
            && (count($this->action) !== 2 || !is_string($this->action[0] ?? null) || !is_string($this->action[1] ?? null))
        ) {
            $problems[] = "[{$label}] l'action tableau doit être [NomDeClasse, 'methode'] (pas d'instance).";
        }

        foreach ($this->middleware as $item) {
            if (!is_string($item)) {
                $problems[] = "[{$label}] middleware non-chaîne (closure/objet) : utilisez un alias ou un FQCN.";
                break;
            }
        }

        if (!self::isExportable($this->meta)) {
            $problems[] = "[{$label}] les métadonnées contiennent un objet ou une closure.";
        }

        return $problems;
    }

    /**
     * État complet de la route, regex déjà compilées incluses (pas de recompilation au chargement).
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'methods' => $this->methods,
            'uri' => $this->uri,
            'domain' => $this->domain,
            'action' => $this->action,
            'middleware' => $this->middleware,
            'excluded' => $this->excludedMiddleware,
            'wheres' => $this->wheres,
            'defaults' => $this->defaults,
            'meta' => $this->meta,
            'name' => $this->name,
            'namePrefix' => $this->namePrefix,
            'regex' => $this->regex,
            'hostRegex' => $this->hostRegex,
            'paramNames' => $this->paramNames,
            'hostParamNames' => $this->hostParamNames,
        ];
    }

    /**
     * Reconstruit une route depuis toArray() sans recompiler les regex.
     * À n'utiliser que sur des données issues d'un cache généré par l'application.
     *
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        foreach (['methods', 'uri', 'action', 'regex', 'paramNames'] as $key) {
            if (!array_key_exists($key, $data)) {
                throw new InvalidArgumentException("Données de route en cache incomplètes : clé [{$key}] absente.");
            }
        }

        $route = (new ReflectionClass(self::class))->newInstanceWithoutConstructor();

        $route->methods = $data['methods'];
        $route->uri = $data['uri'];
        $route->action = $data['action'];
        $route->domain = $data['domain'] ?? null;
        $route->middleware = $data['middleware'] ?? [];
        $route->excludedMiddleware = $data['excluded'] ?? [];
        $route->wheres = $data['wheres'] ?? [];
        $route->defaults = $data['defaults'] ?? [];
        $route->meta = $data['meta'] ?? [];
        $route->name = $data['name'] ?? null;
        $route->namePrefix = $data['namePrefix'] ?? '';
        $route->regex = $data['regex'];
        $route->hostRegex = $data['hostRegex'] ?? null;
        $route->paramNames = $data['paramNames'];
        $route->hostParamNames = $data['hostParamNames'] ?? [];

        return $route;
    }

    private static function isExportable(mixed $value): bool
    {
        if (is_array($value)) {
            foreach ($value as $item) {
                if (!self::isExportable($item)) {
                    return false;
                }
            }

            return true;
        }

        return $value === null || is_scalar($value);
    }

    /**
     * @return int|false
     */
    private function run(string $regex, string $subject, ?array &$matches): int|false
    {
        $result = preg_match($regex, $subject, $matches);

        if ($result === false) {
            // Limite de backtrack/JIT atteinte : on refuse de matcher plutôt que de laisser passer.
            error_log(sprintf('[Router] Erreur PCRE (%s) sur la route [%s].', preg_last_error_msg(), $this->uri));
        }

        return $result;
    }

    /**
     * @param list<string> $names
     * @return array<string, string>
     */
    private static function extract(array $matches, array $names, bool $decode = false): array
    {
        $params = [];

        foreach ($names as $name) {
            if (isset($matches[$name]) && $matches[$name] !== '') {
                $params[$name] = $decode ? rawurldecode($matches[$name]) : $matches[$name];
            }
        }

        return $params;
    }

    /**
     * @param string|list<string> $methods
     * @return list<string>
     */
    private static function normalizeMethods(string|array $methods): array
    {
        $list = array_values(array_unique(array_map('strtoupper', (array) $methods)));

        if ($list === []) {
            throw new InvalidArgumentException('Une route requiert au moins une méthode HTTP.');
        }

        foreach ($list as $method) {
            if (!in_array($method, self::ALL_METHODS, true)) {
                throw new InvalidArgumentException("Méthode HTTP non supportée [{$method}].");
            }
        }

        return $list;
    }

    /**
     * Compile l'URI (et l'éventuel domaine) en regex nommées, ancrées et strictes.
     * Le modificateur D empêche "$" de matcher avant un "\n" final ("/posts/1\n").
     */
    private function compile(): void
    {
        $this->paramNames = [];
        $this->hostParamNames = [];

        $this->regex = '#^' . $this->buildPattern($this->uri, self::PATH_CONSTRAINT, $this->paramNames) . '$#D';

        $this->hostRegex = $this->domain === null
            ? null
            : '#^' . $this->buildPattern($this->domain, self::HOST_CONSTRAINT, $this->hostParamNames) . '$#Di';

        if (array_intersect($this->paramNames, $this->hostParamNames) !== []) {
            throw new InvalidArgumentException(
                "La route [{$this->uri}] utilise le même nom de paramètre dans le domaine et dans le chemin."
            );
        }

        foreach ([$this->regex, $this->hostRegex] as $regex) {
            if ($regex !== null && @preg_match($regex, '') === false) {
                throw new InvalidArgumentException(
                    "Le pattern de la route [{$this->uri}] est invalide (paramètre dupliqué ou contrainte incorrecte)."
                );
            }
        }
    }

    /**
     * Alterne texte littéral (échappé via preg_quote) et paramètres ({name} / {name?}).
     * Un paramètre optionnel rend tout le segment "/{name}" optionnel (pas de "//").
     *
     * @param list<string> $names
     */
    private function buildPattern(string $template, string $defaultConstraint, array &$names): string
    {
        $result = '';
        $length = strlen($template);
        $i = 0;

        while ($i < $length) {
            $braceStart = strpos($template, '{', $i);

            if ($braceStart === false) {
                $result .= preg_quote(substr($template, $i), '#');
                break;
            }

            if ($braceStart > $i) {
                $result .= preg_quote(substr($template, $i, $braceStart - $i), '#');
            }

            $braceEnd = strpos($template, '}', $braceStart);

            if ($braceEnd === false) {
                $result .= preg_quote(substr($template, $braceStart), '#');
                break;
            }

            $rawContent = substr($template, $braceStart + 1, $braceEnd - $braceStart - 1);
            $optional = str_ends_with($rawContent, '?');
            $paramName = $optional ? substr($rawContent, 0, -1) : $rawContent;

            if ($paramName === '' || !preg_match('/^[a-zA-Z_]\w*$/', $paramName)) {
                $result .= preg_quote(substr($template, $braceStart, $braceEnd - $braceStart + 1), '#');
                $i = $braceEnd + 1;
                continue;
            }

            $names[] = $paramName;
            $constraint = $this->wheres[$paramName] ?? $defaultConstraint;

            if ($optional) {
                if ($result === '/') {
                    // "/{lang?}" : le "/" racine doit rester hors du groupe optionnel, sinon "/" ne matche pas.
                    $result = '/(?:(?<' . $paramName . '>' . $constraint . '))?';
                } elseif (str_ends_with($result, '/')) {
                    $result = substr($result, 0, -1) . '(?:/(?<' . $paramName . '>' . $constraint . '))?';
                } else {
                    $result .= '(?:(?<' . $paramName . '>' . $constraint . '))?';
                }
            } else {
                $result .= '(?<' . $paramName . '>' . $constraint . ')';
            }

            $i = $braceEnd + 1;
        }

        return $result;
    }

    /**
     * Parenthèses équilibrées, en ignorant les caractères échappés et les classes [...].
     */
    private static function hasBalancedGroups(string $pattern): bool
    {
        $depth = 0;
        $inClass = false;
        $length = strlen($pattern);

        for ($i = 0; $i < $length; $i++) {
            $char = $pattern[$i];

            if ($char === '\\') {
                $i++;

                continue;
            }

            if ($inClass) {
                $inClass = $char !== ']';

                continue;
            }

            if ($char === '[') {
                $inClass = true;

                // "[]abc]" et "[^]abc]" : un "]" initial est littéral.
                if (($pattern[$i + 1] ?? '') === '^') {
                    $i++;
                }

                if (($pattern[$i + 1] ?? '') === ']') {
                    $i++;
                }

                continue;
            }

            if ($char === '(') {
                $depth++;
            } elseif ($char === ')' && --$depth < 0) {
                return false;
            }
        }

        return $depth === 0 && !$inClass;
    }

    /**
     * Refuse les contraintes qui casseraient le délimiteur '#', seraient vides,
     * invalides, ou présenteraient un risque évident de ReDoS (quantificateurs imbriqués).
     *
     * @throws InvalidArgumentException
     */
    private function assertSafeConstraint(string $param, string $constraint): void
    {
        if ($constraint === '') {
            throw new InvalidArgumentException("La contrainte du paramètre [{$param}] ne peut pas être vide.");
        }

        if (str_contains($constraint, '#')) {
            throw new InvalidArgumentException(
                "La contrainte du paramètre [{$param}] ne doit pas contenir le caractère '#' (délimiteur de regex)."
            );
        }

        // Une contrainte comme "a)|(?:b" reste valide une fois enveloppée dans "^(?:…)$" mais, insérée
        // dans la regex de la route, créerait une alternative de premier niveau qui contourne l'ancrage.
        if (!self::hasBalancedGroups($constraint)) {
            throw new InvalidArgumentException(
                "La contrainte du paramètre [{$param}] contient des parenthèses non équilibrées."
            );
        }

        if (@preg_match('#^(?:' . $constraint . ')$#', '') === false) {
            throw new InvalidArgumentException(
                "La contrainte regex du paramètre [{$param}] n'est pas une expression régulière valide."
            );
        }

        // Heuristique (best effort) : "(a+)+", "(\w*)*"… provoquent un backtracking exponentiel.
        if (preg_match('/\((?:[^()\\\\]|\\\\.)*[+*](?:[^()\\\\]|\\\\.)*\)[+*{]/', $constraint) === 1) {
            throw new InvalidArgumentException(
                "La contrainte du paramètre [{$param}] contient des quantificateurs imbriqués (risque de ReDoS)."
            );
        }
    }
}