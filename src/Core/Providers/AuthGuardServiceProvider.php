<?php

declare(strict_types=1);

namespace Core\Providers;

use Core\Container\AbstractServiceProvider;
use Core\Security\Auth\AuthManager;
use Core\Security\Auth\Guard\JwtGuard;
use Core\Security\Auth\Guard\SessionGuard;
use Core\Security\Auth\TokenGuard;

final class AuthGuardServiceProvider extends AbstractServiceProvider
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
        AuthManager::class,
    ];

    public function register(): void
    {
        $this->registerAuthManger();
    }

    public function boot(): void
    {
        // Rien pour le moment.
    }

    private function registerAuthManger(): void
    {
        $this->container->singleton(AuthManager::class, function () {
            $auth = new AuthManager('session');
            $auth->extend('web', fn() => $this->get(TokenGuard::class));
            $auth->extend('session', fn() => $this->get(SessionGuard::class));
            $auth->extend('jwt', fn() => $this->get(JwtGuard::class));
            return $auth;
        });
    }
}
