<?php

declare(strict_types=1);

namespace App\Models;

use Core\Database\Model;

/**
 * Adresse autorisée à utiliser une invitation (liste blanche optionnelle).
 */
final class GroupInvitationEmail extends Model
{
    protected static string $table = 'group_invitation_emails';

    /**
     * @return list<string> adresses en minuscules
     */
    public static function emailsFor(int $invitationId): array
    {
        return array_map(
            'strval',
            static::table()->where('invitation_id', '=', $invitationId)->pluck('email')
        );
    }
}