<?php

declare(strict_types=1);

namespace Core\Providers;

use Core\Container\AbstractServiceProvider;
use Core\Security\Hasher;
use Core\Security\HasherInterface;

final class HasherServiceProvider extends AbstractServiceProvider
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
        HasherInterface::class,
        Hasher::class,
    ];

    public function register(): void
    {
        $this->registerHasherInterface();

    }

    public function boot(): void
    {
        // Rien pour le moment.
    }

    /**
     * -----------------------------------------------------------------
     * HasherInterface
     * -----------------------------------------------------------------
     */
    private function registerHasherInterface(): void
    {
        $this->container->singleton(HasherInterface::class, function () {
            $hasher = new Hasher;
            return $hasher;
        });
        $this->container->alias(Hasher::class, HasherInterface::class);
        $this->container->alias('hasher', HasherInterface::class);
    }
}
