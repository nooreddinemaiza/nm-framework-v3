<?php

declare(strict_types=1);

namespace Core\Container;

/**
 * Interface pour les fournisseurs de services
 * Permet d'enregistrer des services dans le container de manière modulaire
 */
interface ServiceProviderInterface
{
    /**
     * Enregistre les services dans le container
     */
    public function register(): void;

    /**
     * Exécute des actions après que tous les services soient enregistrés
     * (optionnel - pour le boot)
     */
    public function boot(): void;
    public function is_provided(): bool;
}
