<?php

declare(strict_types=1);

namespace Core\Providers;

use Core\Container\AbstractServiceProvider;
use Core\Security\Hasher;
use Core\Security\HasherInterface;
use Core\Security\Signer;
use Core\Security\TokenGeneratorInterface;

final class SignerServiceProvider extends AbstractServiceProvider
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
        $this->registerSigner();
    }

    public function boot(): void
    {
        // Rien pour le moment.
    }

    /**
     * -----------------------------------------------------------------
     * Signer
     * -----------------------------------------------------------------
     */
    private function registerSigner(): void
    {
        $this->container->singleton(Signer::class, function () {
            $tokenGenerator = $this->get(TokenGeneratorInterface::class);
            $signer = new Signer($tokenGenerator->generate());
            return $signer;
        });
    }
}
