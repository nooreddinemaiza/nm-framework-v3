<?php

declare(strict_types=1);

namespace App\Models;

use Core\Database\Model;

/**
 * Demande d'un utilisateur pour rejoindre un groupe (privé).
 *
 * @property int         $id
 * @property int         $group_id
 * @property int         $user_id
 * @property string|null $message
 * @property string      $status
 * @property int|null    $reviewed_by
 * @property string|null $reviewed_at
 */
final class GroupJoinRequest extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_EXPIRED = 'expired';

    protected static string $table = 'group_join_requests';

    public static function findPending(int $groupId, int $userId): ?static
    {
        /** @var static|null $request */
        $request = static::where('group_id', '=', $groupId)
            ->where('user_id', '=', $userId)
            ->where('status', '=', self::STATUS_PENDING)
            ->first();

        return $request;
    }

    /**
     * @return list<static>
     */
    public static function pendingForGroup(int $groupId): array
    {
        /** @var list<static> $rows */
        $rows = static::table()
            ->where('group_id', '=', $groupId)
            ->where('status', '=', self::STATUS_PENDING)
            ->orderBy('created_at', 'ASC')
            ->get();

        return $rows;
    }

    public static function countPendingForUser(int $userId): int
    {
        return static::table()
            ->where('user_id', '=', $userId)
            ->where('status', '=', self::STATUS_PENDING)
            ->count();
    }

    public static function lastRejection(int $groupId, int $userId): ?static
    {
        /** @var static|null $request */
        $request = static::where('group_id', '=', $groupId)
            ->where('user_id', '=', $userId)
            ->where('status', '=', self::STATUS_REJECTED)
            ->orderBy('reviewed_at', 'DESC')
            ->first();

        return $request;
    }

    /**
     * Toutes les demandes d'un groupe (pour le modal de gestion).
     *
     * @return list<static>
     */
    public static function allForGroup(int $groupId): array
    {
        /** @var list<static> $rows */
        $rows = static::table()
            ->where('group_id', '=', $groupId)
            ->orderBy('created_at', 'DESC')
            ->get();

        return $rows;
    }

    public function isPending(): bool
    {
        return (string) $this->getAttribute('status') === self::STATUS_PENDING;
    }

    public function group(): ?Group
    {
        return Group::find((int) $this->getAttribute('group_id'));
    }

    public function user(): ?User
    {
        return User::find((int) $this->getAttribute('user_id'));
    }
}
