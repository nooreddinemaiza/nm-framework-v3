<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\GroupInvitation;

/**
 * Émis après la création d'une invitation. Un listener (à écrire selon votre
 * système de mail) envoie le lien aux adresses de la liste blanche, s'il y en a.
 * Le jeton en clair n'existe que dans cet événement et dans la réponse HTTP.
 */
final class GroupInvitationCreated
{
    /** @param list<string> $emails */
    public function __construct(
        public readonly GroupInvitation $invitation,
        public readonly string $token,
        public readonly array $emails,
        public readonly int $invitedBy,
    ) {
    }
}