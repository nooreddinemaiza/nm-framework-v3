<?php

declare(strict_types=1);

namespace Core\Services;

use Core\Application\ApplicationInterface;
use Core\Container\ContainerInterface;
use Core\Container\ServiceProviderInterface;
use Core\Routing\Router;
use Core\View\ViewFactory;

final class IndependentServiceProvider implements ServiceProviderInterface
{
    public function __construct(
        private readonly ContainerInterface $container,
        private readonly ApplicationInterface $application,
        private readonly IndependentServiceDefinition $definition,
        private readonly ServiceProviderInterface $provider,
    ) {
    }

    public function register(): void
    {
        $this->provider->register();
    }

    public function boot(): void
    {
        if ($this->definition->components['views']) {
            $this->container->get(ViewFactory::class)
                ->finder()
                ->addPath($this->definition->componentPath('views'), prepend: true);
        }

        $this->provider->boot();

        if ($this->definition->components['routes']) {
            $router = $this->application->router();
            if (!$router instanceof Router) {
                throw new \RuntimeException('Le routeur du framework n’est pas disponible.');
            }
            $routes = $router->getRoutes();
            $routeCount = $routes->count();
            $router->group(
                ['name' => 'service.' . $this->definition->id . '.'],
                $this->definition->componentPath('routes')
            );
            $routes->prioritize(array_slice($routes->all(), $routeCount));
        }
    }

    public function is_provided(): bool
    {
        return $this->provider->is_provided();
    }

    public function serviceId(): string
    {
        return $this->definition->id;
    }

    /**
     * @return list<string>
     */
    public function dependencies(): array
    {
        return $this->definition->dependencies;
    }
}
