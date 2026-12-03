<?php

declare(strict_types=1);

namespace Core\Realtime\Access;

use Core\Security\Auth\AuthenticatableInterface;

/**
 * Le fournisseur de ticket ne décide plus des canaux (plus de queues) :
 * il ne dit que QUI est l'utilisateur (groupes, rôles). Les canaux sont décidés
 * par les règles (RuleEngine), et seulement pour les organisations actives.
 */
interface TicketProviderInterface
{
    /**
     * @return array{groups: list<int|string>, roles: list<string>, role_ids: list<string>}
     *         roles = slugs, role_ids = ids des mêmes rôles
     */
    public function memberships(int|AuthenticatableInterface $user): array;

    /** L'utilisateur peut-il obtenir un ticket ? (utilisateur existant + au moins une organisation active) */
    public function canConnect(int $userId): bool;
}