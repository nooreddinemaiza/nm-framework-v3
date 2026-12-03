<?php

declare(strict_types=1);

namespace Core\Providers;

use Core\Container\AbstractServiceProvider;
use Core\Events\EventDispatcher;

class EventServiceProvider extends AbstractServiceProvider
{
    public function register(): void
    {
        $this->registerEventDispatcher();
    }
    private function registerEventDispatcher()
    {
        $this->container->singleton(EventDispatcher::class, function () {
            return new EventDispatcher(
                $this->container
            );
        });
    }
}
