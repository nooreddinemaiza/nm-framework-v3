<?php

declare(strict_types=1);

namespace Core\Providers;

use Core\Application\ApplicationInterface;
use Core\Config\Contracts\EnvironmentInterface;
use Core\Config\Environment;
use Core\Container\AbstractServiceProvider;

class EnvironmentServiceProvider extends AbstractServiceProvider
{
    public function register(): void
    {
        $this->registerEnvironment();
    }

    private function registerEnvironment(): void
    {
        $this->container->singleton(EnvironmentInterface::class, function () {
            $app = $this->container->has(ApplicationInterface::class)
                ? $this->container->get(ApplicationInterface::class)
                : $this->app();
            return new Environment(
                files: $app->files(),
                reader: $app->fileReader(),
                writer: $app->fileWriter(),
                logger: $app->logger(),
                fileName: '.env'
            );
        });
        $this->container->alias('env', EnvironmentInterface::class);
    }
}
