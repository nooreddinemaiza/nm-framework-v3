<?php

declare(strict_types=1);

namespace Core\Middleware;

use Closure;

final class MiddlewareResolver
{
    /** @var array<string, class-string<MiddlewareInterface>> */
    private array $aliases = [];

    /** @var array<string, list<string>> */
    private array $groups = [];

    public function alias(string $name, string $class): static
    {
        $this->aliases[$name] = $class;

        return $this;
    }

    /**
     * @param list<string> $middleware Alias, noms de groupes ou FQCN, mélangeables.
     */
    public function group(string $name, array $middleware): static
    {
        $this->groups[$name] = $middleware;

        return $this;
    }

    /**
     * @param list<MiddlewareInterface|Closure|string> $middleware
     * @return list<MiddlewareInterface|Closure|string>
     */
    public function resolve(array $middleware): array
    {
        $resolved = [];

        foreach ($middleware as $item) {
            // Une Closure ou une instance déjà construite n'a pas d'alias/groupe
            // à résoudre : elle traverse le résolveur telle quelle.
            if (!is_string($item)) {
                $resolved[] = $item;
                continue;
            }

            $resolved = [...$resolved, ...$this->expand($item)];
        }

        return $this->deduplicate($resolved);
    }

    /**
     * @return list<string>
     */
    private function expand(string $item): array
    {
        [$name, $parameters] = $this->splitParameters($item);

        if (isset($this->groups[$name])) {
            $expanded = [];

            foreach ($this->groups[$name] as $sub) {
                $expanded = [...$expanded, ...$this->expand($sub)];
            }

            return $expanded;
        }

        $class = $this->aliases[$name] ?? $name;

        // On rattache les paramètres éventuels au FQCN résolu, pour que le
        // pipeline puisse les extraire au moment de l'instanciation.
        return [$parameters === null ? $class : $class . ':' . $parameters];
    }

    /**
     * Sépare "throttle:60,1" en ["throttle", "60,1"], ou ["throttle", null]
     * si aucun paramètre n'est fourni.
     *
     * @return array{0: string, 1: string|null}
     */
    private function splitParameters(string $item): array
    {
        $pos = strpos($item, ':');

        if ($pos === false) {
            return [$item, null];
        }

        return [substr($item, 0, $pos), substr($item, $pos + 1)];
    }
    /**
     * Dédoublonne par nom de classe (les alias sont déjà résolus en FQCN par
     * expand() à ce stade). Deux règles distinctes et volontairement séparées :
     *
     * - POSITION : celle de la PREMIÈRE occurrence. L'ordre d'exécution du
     *   pipeline (ex: Throttle avant Maintenance) est fixé par le middleware
     *   par défaut/global et ne doit pas se décaler selon l'endroit où une
     *   route vient surcharger les paramètres.
     * - VALEUR (paramètres) : celle de la DERNIÈRE occurrence. C'est elle qui
     *   porte la surcharge la plus spécifique (route > groupe > défaut).
     *
     * @param list<MiddlewareInterface|Closure|string> $middleware
     * @return list<MiddlewareInterface|Closure|string>
     */
    private function deduplicate(array $middleware): array
    {
        $firstPosition = [];
        $winningValue = [];

        foreach ($middleware as $position => $item) {
            $key = match (true) {
                $item instanceof Closure => 'closure#' . spl_object_id($item),
                $item instanceof MiddlewareInterface => 'instance#' . spl_object_id($item),
                default => explode(':', $item, 2)[0], // "Throttle:10,500" -> "Throttle"
            };

            $firstPosition[$key] ??= $position;
            $winningValue[$key] = $item; // écrasé à chaque occurrence -> la dernière survit
        }

        asort($firstPosition); // trie les clés par position de première apparition

        return array_map(
            fn(string $key): MiddlewareInterface|Closure|string => $winningValue[$key],
            array_keys($firstPosition),
        );
    }
}