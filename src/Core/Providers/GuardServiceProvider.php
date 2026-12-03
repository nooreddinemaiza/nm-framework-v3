<?php

declare(strict_types=1);

namespace Core\Providers;

use Core\Container\AbstractServiceProvider;
use Core\Http\Request;
use Core\Security\Auth\Guard\JwtGuard;
use Core\Security\Auth\Guard\SessionGuard;
use Core\Security\Auth\GuardInterface;
use Core\Security\Auth\Jwt\JwtManager;
use Core\Security\Auth\TokenGuard;
use Core\Security\Auth\UserProviderInterface;
use Core\Security\Encrypter;

final class GuardServiceProvider extends AbstractServiceProvider
{
    /**
     * Ce provider n'est pas différé.
     */
    protected bool $defer = false;

    /**
     * Services fournis.
     *
     * @var string[]
     */
    protected array $provides = [
        GuardInterface::class,
        SessionGuard::class,
        TokenGuard::class,
        JwtGuard::class
    ];

    public function register(): void
    {
        $this->registerSessionGuard();
        $this->registerJwtGuard();
        $this->registerTokenGuard();
    }

    public function boot(): void
    {
        // Rien pour le moment.
    }

    /**
     * -----------------------------------------------------------------
     * SessionGuard
     * -----------------------------------------------------------------
     */
    private function registerSessionGuard(): void
    {
        $session = $this->app()->session();
        $userProvider = $this->container->has(UserProviderInterface::class) ? $this->container->get(UserProviderInterface::class) : null;
        if ($userProvider) {
            $sessionGuard = new SessionGuard($session, $userProvider);
            $this->container->singleton(SessionGuard::class, function () use ($sessionGuard) {
                return $sessionGuard;
            });
        }
    }
    /**
     * -----------------------------------------------------------------
     * TokenGuard
     * -----------------------------------------------------------------
     */
    private function registerTokenGuard(): void
    {
        $jwtManager = $this->has(JwtManager::class) ? $this->get(JwtManager::class) : null;
        if ($jwtManager) {
            $this->container->singleton(TokenGuard::class, function () use ($jwtManager) {
                $userProvider = $this->container->has(UserProviderInterface::class) ? $this->container->get(UserProviderInterface::class) : null;
                return new TokenGuard(Request::fromGlobals(), $jwtManager, $userProvider);
            });
        }
    }
    /**
     * -----------------------------------------------------------------
     * JwtGuard
     * -----------------------------------------------------------------
     */
    private function registerJwtGuard(): void
    {
        $key = Encrypter::generateKey();
        $jwtManager = $this->has(JwtManager::class) ? $this->get(JwtManager::class) : new JwtManager($key);
        if ($jwtManager) {
            $this->container->singleton(JwtGuard::class, function () use ($jwtManager) {
                $userProvider = $this->container->has(UserProviderInterface::class) ? $this->container->get(UserProviderInterface::class) : null;
                return new JwtGuard(Request::fromGlobals(), $jwtManager, $userProvider);
            });
        }
    }
}
