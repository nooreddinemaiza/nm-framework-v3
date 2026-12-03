<?php

declare(strict_types=1);

namespace Core\Container;

use Closure;
use Core\Application\ApplicationInterface;
use Core\Container\ContainerInterface;
use Core\Container\ServiceProviderInterface;

abstract class AbstractServiceProvider implements ServiceProviderInterface
{
    protected ContainerInterface $container;

    public function __construct(ContainerInterface $container)
    {
        $this->container = $container;
    }

    /**
     * Indique si le provider doit être chargé en mode lazy
     */
    protected bool $defer = false;

    /**
     * Indique si le provider doit être chargé en mode lazy
     */
    protected bool $provided = true;

    /**
     * Liste des services fournis par ce provider (pour le lazy loading)
     */
    protected array $provides = [];

    /**
     * Retourne les services fournis (pour le lazy loading)
     */
    public function provides(): array
    {
        return $this->provides;
    }

    /**
     * Indique si le provider est différé
     */
    public function isDeferred(): bool
    {
        return $this->defer;
    }

    public function is_provided(): bool
    {
        return $this->provided;
    }
    protected function provided(bool $provided = true): void
    {
        $this->provided = $provided;
    }
    /**
     * Méthode de boot (optionnelle)
     */
    public function boot(): void
    {
        // À surcharger si nécessaire
    }

    protected function bind(
        string $abstract,
        Closure|string|null $concrete = null,
    ): void {
        $this->container->bind($abstract, $concrete);
    }
    protected function singleton(
        string $abstract,
        Closure|string|null $concrete = null,
    ): void {
        $this->container->singleton($abstract, $concrete);
    }

    protected function instance(
        string $abstract,
        mixed $instance,
    ): void {
        $this->container->instance($abstract, $instance);
    }

    protected function make(
        string $abstract,
        array $parameters = [],
    ): mixed {
        return $this->container->make($abstract, $parameters);
    }

    protected function has(string $abstract): bool
    {
        return $this->container->has($abstract);
    }
    protected function get(string $abstract): mixed
    {
        return $this->container->get($abstract);
    }
    protected function app(): ApplicationInterface
    {
        return $this->container->has(ApplicationInterface::class) ? $this->container->get(ApplicationInterface::class) : $this->app();
    }
}
