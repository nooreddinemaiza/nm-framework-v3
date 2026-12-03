<?php

declare(strict_types=1);

namespace Core\Providers;

use Core\Container\AbstractServiceProvider;
use Core\Security\Auth\Provider\DatabaseUserProvider;
use Core\Security\Auth\Provider\InMemoryUserProvider;
use Core\Security\Auth\UserProviderInterface;
use Core\Security\HasherInterface;

final class UserProviderServiceProvider extends AbstractServiceProvider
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
        InMemoryUserProvider::class,
        DatabaseUserProvider::class
    ];

    public function register(): void
    {
        $this->inMemoryUserProvider();
        $this->databaseUserProvider();
    }

    public function boot(): void
    {
        // Rien pour le moment.
    }

    private function inMemoryUserProvider(): void
    {
        $this->container->singleton(InMemoryUserProvider::class, function () {
            return new InMemoryUserProvider($this->get(HasherInterface::class));
        });
    }
    private function databaseUserProvider(): void
    {
        $this->container->singleton(DatabaseUserProvider::class, function () {
            return new DatabaseUserProvider($this->get(HasherInterface::class));
        });
        $this->container->alias(UserProviderInterface::class, DatabaseUserProvider::class);
    }
}
