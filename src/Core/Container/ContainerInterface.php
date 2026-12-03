<?php

declare(strict_types=1);

namespace Core\Container;

use Closure;

interface ContainerInterface
{
    /**
     * Enregistre une liaison abstraite -> concrète.
     *
     * @param string $abstract Interface, classe, ou clé logique (ex: "cache").
     * @param Closure|class-string|null $concrete Closure factory, nom de classe,
     *        ou null pour lier $abstract à lui-même (autowiring direct).
     */
    public function bind(string $abstract, Closure|string|null $concrete = null, bool $shared = false): void;

    /**
     * Raccourci pour bind(..., shared: true) : une seule instance sur toute la durée de vie du container.
     */
    public function singleton(string $abstract, Closure|string|null $concrete = null): void;

    /**
     * Enregistre une instance déjà construite comme singleton.
     */
    public function instance(string $abstract, mixed $instance): void;

    /**
     * Déclare un alias : make('db') résoudra en fait ConnectionInterface::class par exemple.
     */
    public function alias(string $alias, string $abstract): void;

    /**
     * Résout une entrée, avec possibilité de forcer certains paramètres du constructeur.
     *
     * @param class-string $abstract
     * @param array<string, mixed> $parameters Paramètres nommés forcés (non résolus automatiquement).
     */
    public function make(string $abstract, array $parameters = []): mixed;

    /**
     * Compatibilité avec la signature PSR-11 get($id) — sans paramètres additionnels.
     */
    public function get(string $id): mixed;

    /**
     * Indique si le container sait résoudre cette entrée (liaison explicite ou classe instantiable).
     */
    public function has(string $id): bool;

    /**
     * Invoque un callable (Closure, [objet, 'methode'], "Classe@methode", "Classe::methode")
     * en injectant automatiquement ses dépendances typées.
     *
     * @param array<string, mixed> $parameters
     */
    public function call(callable|array|string $callback, array $parameters = []): mixed;
}
