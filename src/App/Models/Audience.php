<?php

declare(strict_types=1);

namespace App\Models;

use InvalidArgumentException;

/**
 * Cible d'une notification. Objet valeur (pas un modèle) : on l'obtient via
 * les fabriques et on le passe à Notification::send().
 *
 *   Audience::user($user)
 *   Audience::role('moderator')        // slug, id ou Role
 *   Audience::group($group)            // slug, id ou Group
 *   Audience::broadcast()
 */
final class Audience
{
    public const USER = 'user';
    public const ROLE = 'role';
    public const GROUP = 'group';
    public const BROADCAST = 'broadcast';

    private function __construct(
        public readonly string $type,
        public readonly ?int $id = null,
    ) {
    }

    public static function user(User|int $user): self
    {
        return new self(self::USER, $user instanceof User ? (int) $user->getKey() : $user);
    }

    /**
     * Convenience factory for bulk user audiences.
     *
     * @param list<User|int> $users
     * @return list<self>
     */
    public static function users(array $users): array
    {
        return array_map(
            static fn(User|int $user): self => self::user($user),
            $users
        );
    }

    public static function role(Role|int|string $role): self
    {
        if ($role instanceof Role) {
            $id = (int) $role->getKey();
        } elseif (is_string($role)) {
            $found = Role::findBySlug($role)
                ?? throw new InvalidArgumentException("Rôle introuvable : {$role}");
            $id = (int) $found->getKey();
        } else {
            $id = $role;
        }

        return new self(self::ROLE, $id);
    }

    public static function group(Group|int|string $group): self
    {
        if ($group instanceof Group) {
            $id = (int) $group->getKey();
        } elseif (is_string($group)) {
            $found = Group::findBySlug($group)
                ?? throw new InvalidArgumentException("Groupe introuvable : {$group}");
            $id = (int) $found->getKey();
        } else {
            $id = $group;
        }

        return new self(self::GROUP, $id);
    }

    public static function broadcast(): self
    {
        return new self(self::BROADCAST);
    }
}