<?php

declare(strict_types=1);

namespace Core\Container;

abstract class ServiceProvider implements ServiceProviderInterface
{
    public function __construct(protected readonly Container $app)
    {
    }

    /**
     * Enregistre les liaisons dans le container (bind/singleton/instance uniquement).
     *
     * Ne JAMAIS résoudre d'autre service ici via $this->app->make() : à ce stade,
     * tous les providers n'ont pas encore fini de s'enregistrer. Utiliser boot() pour ça.
     */
    abstract function register(): void;

    /**
     * Exécuté une fois que TOUS les providers ont été enregistrés.
     * C'est ici qu'on peut résoudre des services et faire de la config inter-providers.
     */
    public function boot(): void
    {
        // Optionnel : à surcharger si besoin.
    }
}
