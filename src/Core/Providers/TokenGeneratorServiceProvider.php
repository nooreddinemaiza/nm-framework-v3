<?php

declare(strict_types=1);

namespace Core\Providers;

use Core\Container\AbstractServiceProvider;
use Core\Security\TokenGenerator;
use Core\Security\TokenGeneratorInterface;

final class TokenGeneratorServiceProvider extends AbstractServiceProvider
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
        TokenGeneratorInterface::class,
    ];

    public function register(): void
    {
        $this->registerTokenGeneratorInterface();
    }

    public function boot(): void
    {
        // Rien pour le moment.
    }

    /**
     * -----------------------------------------------------------------
     * TokenGeneratorInterface
     * -----------------------------------------------------------------
     */
    private function registerTokenGeneratorInterface(): void
    {
        $this->container->singleton(TokenGeneratorInterface::class, function () {
            $tokenGenerator = new TokenGenerator;
            return $tokenGenerator;
        });
    }
}
