<?php

declare(strict_types=1);

namespace App\Models;

use Core\Database\Model;
use InvalidArgumentException;

/**
 * Appartenance d'un utilisateur à un groupe (table pivot `group_user`).
 *
 * Le rôle porté ici (`role_in_group`) est distinct des rôles applicatifs
 * globaux (Role / RoleUser) : il ne s'applique qu'à l'intérieur du groupe.
 *
 * @property int    $id
 * @property int    $group_id
 * @property int    $user_id
 * @property string $role_in_group
 * @property string $joined_at
 */
final class GroupUser extends Model
{
    public const ROLE_MEMBER = 'member';
    public const ROLE_ADMIN = 'admin';

    /** @var list<string> */
    public const ROLES = [self::ROLE_MEMBER, self::ROLE_ADMIN];

    // Sans cette propriété, getTable() déduirait "group_users".
    protected static string $table = 'group_user';

    /**
     * @throws InvalidArgumentException si le rôle n'est pas reconnu
     */
    public static function assertValidRole(string $role): void
    {
        if (!in_array($role, self::ROLES, true)) {
            throw new InvalidArgumentException(
                "Rôle de groupe invalide : {$role}. Valeurs autorisées : " . implode(', ', self::ROLES)
            );
        }
    }

    public static function findMembership(int $groupId, int $userId): ?static
    {
        /** @var static|null $membership */
        $membership = static::where('group_id', '=', $groupId)
            ->where('user_id', '=', $userId)
            ->first();

        return $membership;
    }

    /**
     * Identifiants des utilisateurs membres d'un groupe.
     *
     * @return list<int>
     */
    public static function userIdsForGroup(int $groupId, ?string $role = null): array
    {
        $query = static::table()->where('group_id', '=', $groupId);

        if ($role !== null) {
            $query->where('role_in_group', '=', $role);
        }

        return array_map('intval', $query->pluck('user_id'));
    }

    /**
     * Identifiants des groupes auxquels appartient un utilisateur.
     *
     * @return list<int>
     */
    public static function groupIdsForUser(int $userId): array
    {
        return array_map(
            'intval',
            static::table()->where('user_id', '=', $userId)->pluck('group_id')
        );
    }
    // L'utilisateur peut quitter le groupe ou non (par défaut can_leave = true )
    public function canLeave(): bool
    {
        return (bool) $this->can_leave;
    }
    public function getRole(): string
    {
        return (string) $this->getAttribute('role_in_group', self::ROLE_MEMBER);
    }

    public function isAdmin(): bool
    {
        return $this->getRole() === self::ROLE_ADMIN;
    }
    public function isMember(): bool
    {
        return $this->getRole() === self::ROLE_MEMBER;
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