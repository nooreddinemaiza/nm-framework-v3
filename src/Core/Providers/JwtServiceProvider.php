<?php

declare(strict_types=1);

namespace Core\Providers;

use Core\Container\AbstractServiceProvider;
use Core\Security\Auth\Jwt\JwtManager;
use Core\Security\Encrypter;

final class JwtServiceProvider extends AbstractServiceProvider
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
        JwtManager::class,
    ];

    public function register(): void
    {
        $this->registerJwtManager();
    }

    public function boot(): void
    {
        // Rien pour le moment.
    }

    /**
     * -----------------------------------------------------------------
     * JwtManager
     * -----------------------------------------------------------------
     */
    private function registerJwtManager(): void
    {

        $this->container->singleton(JwtManager::class, function (){
            return new JwtManager(Encrypter::generateKey());
        });
    }
}
