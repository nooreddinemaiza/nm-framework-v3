<?php

declare(strict_types=1);

namespace Core\Routing;

use ArrayIterator;
use Countable;
use IteratorAggregate;
use LogicException;
use Traversable;

/**
 * @implements IteratorAggregate<int, Route>
 */
final class RouteCollection implements Countable, IteratorAggregate
{
    /** Clé d'index des routes dont le premier segment est dynamique. */
    private const WILDCARD = '';

    /** @var list<Route> routes dans l'ordre d'enregistrement */
    private array $routes = [];

    /** @var array<int, int> spl_object_id(Route) => position d'enregistrement */
    private array $order = [];

    /** @var array<string, array<string, list<Route>>>|null méthode => premier segment => routes */
    private ?array $index = null;

    /** @var array<string, array<string, list<Route>>> méthode => segment => candidates fusionnées et triées (mémoïsé) */
    private array $merged = [];

    /** @var array<int, list<int>> spl_object_id(Route) => clé de spécificité (mémoïsé) */
    private array $specificity = [];

    /** Routes déjà ordonnées par priorité (cache généré) : le tri par spécificité est sauté. */
    private bool $sorted = false;

    /** @var array<string, Route>|null */
    private ?array $nameIndex = null;

    /** @var list<Route> triées de la plus spécifique (préfixe le plus long) à la plus générale */
    private array $fallbacks = [];

    public function add(Route $route): Route
    {
        $this->order[spl_object_id($route)] = count($this->routes);
        $this->routes[] = $route;
        $this->index = null;
        $this->merged = [];
        $this->specificity = [];
        $this->nameIndex = null;

        return $route;
    }

    /**
     * Move the supplied routes ahead of existing routes with equal specificity.
     *
     * @param list<Route> $routes
     */
    public function prioritize(array $routes): void
    {
        if ($routes === []) {
            return;
        }

        $priority = [];
        foreach ($routes as $route) {
            if ($route instanceof Route && in_array($route, $this->routes, true)) {
                $priority[spl_object_id($route)] = $route;
            }
        }
        if ($priority === []) {
            return;
        }

        $priorityIds = array_fill_keys(array_keys($priority), true);
        $this->routes = [
            ...array_values($priority),
            ...array_values(array_filter(
                $this->routes,
                static fn(Route $route): bool => !isset($priorityIds[spl_object_id($route)])
            )),
        ];
        $this->order = [];
        foreach ($this->routes as $position => $route) {
            $this->order[spl_object_id($route)] = $position;
        }

        $this->index = null;
        $this->merged = [];
        $this->specificity = [];
        $this->sorted = false;
        $this->nameIndex = null;
    }

    /**
     * Enregistre une route "fallback" (404 personnalisée), hors index de matching normal.
     */
    public function addFallback(Route $route): Route
    {
        $this->fallbacks[] = $route;
        usort($this->fallbacks, static fn (Route $a, Route $b): int => strlen($b->getUri()) <=> strlen($a->getUri()));

        return $route;
    }

    /**
     * @return list<Route>
     */
    public function getFallbacks(): array
    {
        return $this->fallbacks;
    }

    /**
     * @return list<Route>
     */
    public function get(string $method): array
    {
        $method = strtoupper($method);

        return array_values(array_filter(
            $this->routes,
            static fn (Route $route): bool => in_array($method, $route->getMethods(), true)
        ));
    }

    /**
     * @return list<Route>
     */
    public function all(): array
    {
        return $this->routes;
    }

    /**
     * Indique que les routes ont été ajoutées dans l'ordre de priorité final (cache généré
     * par RouteCache::dump()) : seul l'ordre d'enregistrement départage alors les candidates.
     */
    public function markSorted(): void
    {
        $this->sorted = true;
        $this->merged = [];
    }

    /**
     * Routes candidates pour (méthode, chemin), de la plus spécifique à la plus générale
     * (statique avant dynamique, voir Route::getSpecificity()) ; à égalité, ordre d'enregistrement.
     * Le premier segment littéral sert d'index. La fusion segment + routes jokers est faite
     * paresseusement et mémoïsée : seul le bucket réellement demandé est trié.
     *
     * @return list<Route>
     */
    public function candidates(string $method, string $path): array
    {
        $bucket = $this->index()[$method] ?? [];
        $segment = explode('/', ltrim($path, '/'), 2)[0];
        $key = ($segment !== '' && isset($bucket[$segment])) ? (string) $segment : self::WILDCARD;

        return $this->merged[$method][$key] ??= $this->mergeBucket($bucket, $key);
    }

    /**
     * Recherche par nom. L'index est reconstruit en cas d'échec : ->name() est souvent
     * appelé sur la Route APRÈS son ajout à la collection (API fluide), donc un index
     * figé deviendrait périmé.
     */
    public function getByName(string $name): ?Route
    {
        $route = ($this->nameIndex ?? $this->buildNameIndex())[$name] ?? null;

        if ($route !== null && $route->getName() === $name) {
            return $route;
        }

        return $this->buildNameIndex()[$name] ?? null;
    }

    /**
     * À appeler au démarrage (ou avant un cache de routes) : deux routes ne doivent
     * pas partager le même nom, sinon l'une d'elles devient silencieusement inatteignable
     * pour la génération d'URL.
     *
     * @throws LogicException
     */
    public function assertUniqueNames(): void
    {
        $seen = [];

        foreach ($this->routes as $route) {
            $name = $route->getName();

            if ($name === null) {
                continue;
            }

            if (isset($seen[$name])) {
                throw new LogicException(sprintf(
                    'Nom de route dupliqué [%s] : "%s" et "%s".',
                    $name,
                    $seen[$name]->getUri(),
                    $route->getUri()
                ));
            }

            $seen[$name] = $route;
        }
    }

    /**
     * Routes dans l'ordre de priorité final (spécificité décroissante, puis ordre d'enregistrement).
     * Utilisé par RouteCache::dump() pour écrire un cache déjà trié.
     *
     * @return list<Route>
     */
    public function sortedRoutes(): array
    {
        $routes = $this->routes;

        if (!$this->sorted) {
            usort($routes, $this->compare(...));
        }

        return $routes;
    }

    /**
     * Détecte les routes en conflit :
     *  - doublons : même domaine, même forme d'URI (noms de paramètres ignorés, contraintes conservées)
     *    et au moins une méthode en commun (la seconde est inatteignable) ;
     *  - routes statiques masquées : le chemin d'une route statique est déjà servi par une route
     *    qui la précède dans l'ordre final (même domaine, méthode commune).
     *
     * @return list<string> Un message par conflit, listant les deux routes.
     */
    public function findConflicts(): array
    {
        $problems = [];
        $signatures = [];
        $duplicated = [];

        foreach ($this->routes as $route) {
            $signature = ($route->getDomain() ?? '') . '|' . $this->shape($route);

            foreach ($signatures[$signature] ?? [] as $other) {
                if (array_intersect($other->getMethods(), $route->getMethods()) !== []) {
                    $problems[] = sprintf(
                        'Doublon : %s et %s déclarent la même URI : la seconde est inatteignable.',
                        $this->describe($other),
                        $this->describe($route)
                    );
                    $duplicated[spl_object_id($route)] = true;
                }
            }

            $signatures[$signature][] = $route;
        }

        $sorted = $this->sortedRoutes();

        foreach ($sorted as $position => $static) {
            if (str_contains($static->getUri(), '{') || isset($duplicated[spl_object_id($static)])) {
                continue;
            }

            $host = $static->getDomain();

            if ($host !== null && str_contains($host, '{')) {
                continue;
            }

            for ($i = 0; $i < $position; $i++) {
                $earlier = $sorted[$i];

                if (
                    $earlier->getDomain() !== $static->getDomain()
                    || array_intersect($earlier->getMethods(), $static->getMethods()) === []
                    || $earlier->matches($static->getUri(), $host) === null
                ) {
                    continue;
                }

                $problems[] = sprintf(
                    'Route masquée : %s est toujours servie par %s, qui la précède.',
                    $this->describe($static),
                    $this->describe($earlier)
                );

                break;
            }
        }

        return $problems;
    }

    /**
     * @throws LogicException Doublons ou routes statiques masquées (toutes listées).
     */
    public function assertNoConflicts(): void
    {
        $problems = $this->findConflicts();

        if ($problems !== []) {
            throw new LogicException("Routes en conflit :\n - " . implode("\n - ", $problems));
        }
    }

    /**
     * @return list<string> Méthodes HTTP ayant au moins une route enregistrée.
     */
    public function methods(): array
    {
        return array_keys($this->index());
    }

    public function count(): int
    {
        return count($this->routes);
    }

    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->routes);
    }

    /**
     * @return array<string, array<string, list<Route>>>
     */
    private function index(): array
    {
        if ($this->index !== null) {
            return $this->index;
        }

        $index = [];

        foreach ($this->routes as $route) {
            $segment = $route->getFirstSegment() ?? self::WILDCARD;

            foreach ($route->getMethods() as $method) {
                $index[$method][$segment][] = $route;
            }
        }

        return $this->index = $index;
    }

    /**
     * @param array<string, list<Route>> $bucket
     * @return list<Route>
     */
    private function mergeBucket(array $bucket, string $key): array
    {
        $routes = $bucket[$key] ?? [];

        if ($key !== self::WILDCARD) {
            $routes = [...$routes, ...($bucket[self::WILDCARD] ?? [])];
        }

        usort($routes, $this->compare(...));

        return $routes;
    }

    private function compare(Route $a, Route $b): int
    {
        if (!$this->sorted) {
            $ka = $this->specificity[spl_object_id($a)] ??= $a->getSpecificity();
            $kb = $this->specificity[spl_object_id($b)] ??= $b->getSpecificity();

            for ($i = 0, $n = max(count($ka), count($kb)); $i < $n; $i++) {
                $x = $ka[$i] ?? Route::W_END;
                $y = $kb[$i] ?? Route::W_END;

                if ($x !== $y) {
                    return $y <=> $x; // la plus spécifique d'abord
                }
            }
        }

        return $this->order[spl_object_id($a)] <=> $this->order[spl_object_id($b)];
    }

    /** URI sans les noms de paramètres : "/a/{id}" et "/a/{slug}" ont la même forme (contraintes comprises). */
    private function shape(Route $route): string
    {
        return (string) preg_replace_callback(
            '#\{([a-zA-Z_]\w*)(\?)?\}#',
            static fn (array $m): string => '{' . $route->getConstraint($m[1]) . (($m[2] ?? '') === '?' ? '?' : '') . '}',
            $route->getUri()
        );
    }

    private function describe(Route $route): string
    {
        return sprintf('[%s %s%s]', implode('|', $route->getMethods()), $route->getUri(), $route->getDomain() !== null ? ' @' . $route->getDomain() : '');
    }

    /**
     * @return array<string, Route>
     */
    private function buildNameIndex(): array
    {
        $this->nameIndex = [];

        foreach ($this->routes as $route) {
            $name = $route->getName();

            if ($name !== null && !isset($this->nameIndex[$name])) {
                $this->nameIndex[$name] = $route;
            }
        }

        return $this->nameIndex;
    }
}