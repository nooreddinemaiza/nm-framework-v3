<?php

declare(strict_types=1);

namespace Core\Security;

/**
 * Résultat immuable d'une évaluation de limite de débit.
 */
final class RateLimitResult
{
    /**
     * @param int $limit Nombre maximal de requêtes dans la fenêtre.
     * @param int $remaining Requêtes restantes (0 si refusé).
     * @param int $retryAfter Secondes à attendre avant de réessayer (0 si autorisé).
     * @param int $resetAt Timestamp Unix de la fin de la fenêtre courante.
     */
    public function __construct(
        public readonly bool $allowed,
        public readonly int $limit,
        public readonly int $remaining,
        public readonly int $retryAfter,
        public readonly int $resetAt,
    ) {
    }
}