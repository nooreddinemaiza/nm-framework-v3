<?php

declare(strict_types=1);

namespace Core\Bridge;

interface AdapterInterface
{
    /**
     * Indique si la dépendance Composer sous-jacente est installée. DOIT être
     * vérifiable sans déclencher d'erreur même si le package est absent (utiliser
     * PackageDetector::classExists(), jamais une instanciation directe).
     */
    public function isAvailable(): bool;

    /**
     * Enregistre les bindings correspondants dans le Container. N'est appelée par
     * BridgeManager QUE si isAvailable() est vrai.
     */
    public function register(): void;
}
