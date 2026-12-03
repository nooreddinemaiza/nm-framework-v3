<?php

declare(strict_types=1);

namespace Core\Providers;

use Core\Config\Config;
use Core\Container\AbstractServiceProvider;
use Core\Logging\FileLogger;
use Core\Logging\LoggerInterface;
use Core\Logging\LogLevel;

class CoreServiceProvider extends AbstractServiceProvider
{
    public function register(): void
    {
        $this->registerConfig();
        $this->registerContainer();
        $this->registerLogger();
    }

    private function registerConfig()
    {
        $config = $this->has(Config::class) ? $this->get(Config::class) : $this->app()->getConfig();
        $this->container->instance(Config::class, $config);
    }
    private function registerContainer()
    {
        $this->container->instance(Config::class, $this->container);
    }
    private function registerLogger()
    {
        $level = $this->app()->config('LOG.LOG_LEVEL', LogLevel::Notice);
        $fileLogger = new FileLogger($this->app()->loggerPath(), $level);
        $this->container->instance(LoggerInterface::class, $fileLogger);
    }
}
