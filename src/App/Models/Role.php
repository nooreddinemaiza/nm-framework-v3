<?php

declare(strict_types=1);

namespace App\Models;

use Core\Database\Model;
use Core\Security\Authorization\PermissionInterface;
use Core\Security\Authorization\RoleInterface;

final class Role extends Model implements RoleInterface, \Core\Realtime\Access\RoleProviderInterface
{
    protected static string $table = 'roles';

    /** @var list<Permission>|null */
    private ?array $permissionsCache = null;

    public static function findBySlug(string $slug): ?static
    {
        /** @var static|null $model */
        $model = static::where('slug', '=', $slug)->first();

        return $model;
    }

    /**
     * Roles that an account at the given level may assign.
     *
     * @return list<static>
     */
    public static function belowLevel(int $level): array
    {
        /** @var list<static> $roles */
        $roles = static::table()
            ->where('level', '<', $level)
            ->orderBy('level', 'DESC')
            ->orderBy('name', 'ASC')
            ->get();

        return $roles;
    }

    public static function getIdBySlug(string $slug): ?static
    {
        $model = static::where('slug', '=', $slug)->select('id', 'name')->first();
        return $model ? $model : null;
    }
    /**
     * retourne les utilisateurs ayant ce rôle
     * @return User[]
     */
    public function usedBy(): array
    {
        $userRoles = RoleUser::where('role_id', '=', $this->id)->select('user_id')->get();
        if (!$userRoles)
            return [];
        $users = [];
        foreach ($userRoles as $role) {
            $user = User::find($role);
            if ($user)
                $users[] = $user;
        }
        return $users;
    }
    /**
     * Rôles attribués à un utilisateur donné, triés du plus élevé au plus bas niveau.
     *
     * @return list<static>
     */
    public static function forUser(int|string $value): array
    {
        $roleIds = array_map(
            static fn(RoleUser $pivot): mixed => $pivot->getAttribute('role_id'),
            RoleUser::where('user_id', '=', $value)->get(),
        );

        if ($roleIds === []) {
            return [];
        }

        /** @var list<static> $roles */
        $roles = array_filter(array_map(
            static fn(mixed $id): ?static => static::find($id),
            $roleIds,
        ));

        usort($roles, static fn(Role $a, Role $b): int => $b->getLevel() <=> $a->getLevel());

        return array_values($roles);
    }
    public function hasRole(string|int $userId, string $role): bool
    {
        return in_array($role, self::forUser($userId));
    }

    /**
     * Rôle de plus haut niveau attribué à un utilisateur, en une seule requête
     * (JOIN + ORDER BY level DESC + LIMIT 1) — contrairement à forUser(), qui
     * charge tous les rôles de l'utilisateur (N+1 via find() dans une boucle)
     * pour ensuite les trier en PHP.
     *
     * Les colonnes sont listées explicitement plutôt que '*' : sans ça, le
     * SELECT ramènerait aussi id/created_at/updated_at de la table pivot
     * role_user, qui écraseraient ceux de roles lors de l'hydratation.
     */
    public static function highestForUser(int|string $userId): ?static
    {
        /** @var static|null $model */
        $model = static::table(static::getTable())
            ->select(
                'roles.id',
                'roles.name',
                'roles.slug',
                'roles.description',
                'roles.level',
                'roles.created_at',
                'roles.updated_at',
            )
            ->join('role_user', 'role_user.role_id', '=', 'roles.id')
            ->where('role_user.user_id', '=', $userId)
            ->orderByDesc('roles.level')
            ->first();

        return $model;
    }

    /**
     * Attribue ce rôle à un utilisateur. Idempotent : ne fait rien si déjà attribué
     * (la contrainte unique en base l'empêcherait de toute façon).
     */
    public function assignTo(int|string $userId): bool
    {
        if ($this->isAssignedTo($userId)) {
            return true;
        }

        RoleUser::create([
            'user_id' => $userId,
            'role_id' => $this->getKey(),
        ]);

        return true;
    }

    /**
     * Retire ce rôle à un utilisateur.
     */
    public function removeFrom(int|string $userId): bool
    {
        $pivot = RoleUser::where('user_id', '=', $userId)
            ->where('role_id', '=', $this->getKey())
            ->first();

        if ($pivot === null) {
            return false;
        }

        return $pivot->delete();
    }
    public function replaceAll(int|string $userId): bool
    {
        $pivots = RoleUser::where('user_id', '=', $userId)
            ->get();

        if ($pivots === []) {
            return false;
        }

        foreach ($pivots as $pivot) {
            if (!$pivot->delete()) {
                return false;
            }
        }

        return $this->assignTo($userId);
    }

    public function is(string $role)
    {
        return $this->getSlug() === $role;
    }
    public function isAssignedTo(int|string $userId): bool
    {
        return RoleUser::where('user_id', '=', $userId)
            ->where('role_id', '=', $this->getKey())
            ->first() !== null;
    }

    public function getLevel(): int
    {
        return (int) $this->getAttribute('level', 0);
    }

    /**
     * Compare le niveau hiérarchique : true si ce rôle est strictement supérieur à $other.
     * Utile pour "un admin ne peut pas modifier un rôle de niveau supérieur au sien".
     */
    public function outranks(RoleInterface $other): bool
    {
        return $this->getLevel() > $other->getLevel();
    }

    public function getSlug(): string
    {
        return (string) $this->getAttribute('slug', '');
    }
    public function getName(): string
    {
        return (string) $this->getAttribute('name', '');
    }
    /**
     * Permissions accordées à ce rôle. Mises en cache sur l'instance : un
     * seul appel à Permission::forRole() par requête HTTP, même si
     * hasPermission() est appelé plusieurs fois sur ce rôle.
     *
     * @return list<Permission>
     */
    public function permissions(): array
    {
        if ($this->permissionsCache === null) {
            $this->permissionsCache = Permission::forRole($this->getKey());
        }

        return $this->permissionsCache;
    }

    /**
     * Invalide le cache de permissions de l'instance. À appeler après
     * grantPermission() ou revokePermission() sur ce rôle, pour ne pas
     * servir une liste périmée.
     */
    public function forgetPermissionsCache(): void
    {
        $this->permissionsCache = null;
    }
    public function hasPermission(string $permissionName): bool
    {
        foreach ($this->permissions() as $permission) {
            if ($permission->getName() === $permissionName) {
                return true;
            }
        }

        return false;
    }

    public function grantPermission(PermissionInterface $permission): bool
    {
        if (!$permission instanceof Permission) {
            return false;
        }

        $result = $permission->grantTo($this);
        $this->forgetPermissionsCache();

        return $result;
    }

    public function revokePermission(PermissionInterface $permission): bool
    {
        if (!$permission instanceof Permission) {
            return false;
        }

        $result = $permission->revokeFrom($this);
        $this->forgetPermissionsCache();

        return $result;
    }
    /**
     * Nombre d'utilisateurs ayant ce rôle. Un simple COUNT sur la pivot,
     * contrairement à usedBy() qui hydrate un User par ligne (N+1).
     */
    public function userCount(): int
    {
        return RoleUser::where('role_id', '=', $this->getKey())->count();
    }

}