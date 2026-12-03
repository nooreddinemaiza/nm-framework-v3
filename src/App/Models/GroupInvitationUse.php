<?php

declare(strict_types=1);

namespace App\Models;

use Core\Database\Model;

/**
 * Journal des utilisations d'une invitation (audit + anti double-usage).
 */
final class GroupInvitationUse extends Model
{
    protected static string $table = 'group_invitation_uses';

    public static function hasUsed(int $invitationId, int $userId): bool
    {
        return static::where('invitation_id', '=', $invitationId)
            ->where('user_id', '=', $userId)
            ->exists();
    }
}