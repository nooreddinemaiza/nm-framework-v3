<?php

declare(strict_types=1);

namespace Core\Providers;

use Core\Container\AbstractServiceProvider;
use Core\Http\Session\Session;
use Core\Middleware\AuthMiddleware;
use Core\Security\Auth\AuthManager;

final class MiddlewareServiceProvider extends AbstractServiceProvider
{
    /**
     * Ce provider n'est pas différé.
     */
    protected bool $defer = true;

    /**
     * Services fournis.
     *
     * @var string[]
     */
    protected array $provides = [
        AuthMiddleware::class,
    ];

    public function register(): void
    {
        $this->registerAuthMiddleware();
    }

    public function boot(): void
    {
        // Rien pour le moment.
    }

    private function registerAuthMiddleware(): void
    {
        $this->container->singleton(AuthMiddleware::class, function () {
            $auth = $this->get(AuthManager::class) ?? new AuthManager('session');
            $session = $this->app()->session() ?? new Session;
            $middleware = new AuthMiddleware($auth, $session);
            return $middleware;
        });
    }
}
