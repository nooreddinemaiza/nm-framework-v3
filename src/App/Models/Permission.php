<?php

declare(strict_types=1);

namespace App\Models;

use Core\Database\Model;
use Core\Security\Authorization\PermissionInterface;

final class Permission extends Model implements PermissionInterface
{
    protected static string $table = 'permissions';
    public const SINGLE_ADMIN_PUBLIC_REGISTRATION_GROUP = 'public_registration.group.manage';

    /** @var array<int, int|null> cache statique : permission_id => ownerLevel */
    private static array $ownerLevelCache = [];

    /**
     * Permissions qui contrôlent le plan d'administration des rôles et des
     * permissions. Elles ne peuvent être effectives que pour le rôle réel
     * super-admin, jamais par héritage depuis un rôle, groupe ou override.
     *
     * @var list<string>
     */
    private const SUPER_ADMIN_ONLY_NAMES = [
        'roles.create',
        'roles.delete',
        'roles.update',
        'permissions.manage',
        'permissions.management',
        'permissions.create',
        'permissions.edit',
        'permissions.delete',
        'console.credentials.manage',
    ];

    /**
     * Permissions accordables uniquement en exception individuelle à un
     * administrateur non-super, et à un seul compte à la fois.
     *
     * @var list<string>
     */
    private const SINGLE_ADMIN_ONLY_NAMES = [
        self::SINGLE_ADMIN_PUBLIC_REGISTRATION_GROUP,
    ];

    /**
     * @return list<string>
     */
    public static function singleAdminOnlyNames(): array
    {
        return self::SINGLE_ADMIN_ONLY_NAMES;
    }

    public static function isSuperAdminOnlyName(string $name): bool
    {
        return in_array($name, self::SUPER_ADMIN_ONLY_NAMES, true);
    }

    /**
     * @return list<int>
     */
    public static function superAdminOnlyIds(): array
    {
        return array_values(array_map(
            static fn(self $permission): int => (int) $permission->getKey(),
            array_filter(
                self::all(),
                static fn(self $permission): bool => $permission->isSuperAdminOnly()
            )
        ));
    }

    /**
     * @return list<int>
     */
    public static function singleAdminOnlyIds(): array
    {
        return array_values(array_map(
            static fn(self $permission): int => (int) $permission->getKey(),
            array_filter(
                self::all(),
                static fn(self $permission): bool => $permission->isSingleAdminOnly()
            )
        ));
    }

    /**
     * @return list<int>
     */
    public static function groupRestrictedIds(): array
    {
        return array_values(array_map(
            static fn(self $permission): int => (int) $permission->getKey(),
            array_filter(
                self::all(),
                static fn(self $permission): bool => $permission->isSuperAdminOnly()
                    || $permission->isSingleAdminOnly()
            )
        ));
    }

    /**
     * @return list<int>
     */
    public static function roleRestrictedIds(): array
    {
        return array_values(array_unique([
            ...self::superAdminOnlyIds(),
            ...self::singleAdminOnlyIds(),
        ]));
    }

    public function isSuperAdminOnly(): bool
    {
        return self::isSuperAdminOnlyName($this->getName());
    }

    public function isSingleAdminOnly(): bool
    {
        return in_array($this->getName(), self::SINGLE_ADMIN_ONLY_NAMES, true);
    }

    public static function findByName(string $name): ?static
    {
        /** @var static|null $model */
        $model = static::where('name', '=', $name)->select("id", "name")->first();
        return $model;
    }

    /**
     * Permissions accordées à un rôle donné.
     *
     * @return list<static>
     */
    public static function forRole(int|string $roleId): array
    {
        $permissionIds = array_map(
            static fn(PermissionRole $pivot): mixed => $pivot->getAttribute('permission_id'),
            PermissionRole::where('role_id', '=', $roleId)->get(),
        );

        if ($permissionIds === []) {
            return [];
        }

        /** @var list<static> $permissions */
        $permissions = array_values(array_filter(array_map(
            static fn(mixed $id): ?static => static::where('id', '=', $id)->select("id", "name")->first(),
            $permissionIds,
        )));

        return $permissions;
    }

    /**
     * Accorde cette permission à un rôle. Idempotent.
     */
    public function grantTo(Role $role): bool
    {
        if ($this->isSingleAdminOnly()) {
            return false;
        }

        if ($this->isSuperAdminOnly() && $role->getSlug() !== User::SUPER_SLUG) {
            return false;
        }

        if ($this->isGrantedTo($role)) {
            return true;
        }

        PermissionRole::create([
            'role_id' => $role->getKey(),
            'permission_id' => $this->getKey(),
        ]);

        return true;
    }

    /**
     * Retire cette permission à un rôle.
     */
    public function revokeFrom(Role $role): bool
    {
        $pivot = PermissionRole::where('role_id', '=', $role->getKey())
            ->where('permission_id', '=', $this->getKey())
            ->first();

        if ($pivot === null) {
            return false;
        }

        return $pivot->delete();
    }

    public function isGrantedTo(Role $role): bool
    {
        return PermissionRole::where('role_id', '=', $role->getKey())
            ->where('permission_id', '=', $this->getKey())
            ->first() !== null;
    }

    /**
     * Accorde cette permission à un groupe. Idempotent.
     */
    public function grantToGroup(Group $group): bool
    {
        if ($this->isSuperAdminOnly() || $this->isSingleAdminOnly()) {
            return false;
        }

        if ($this->isGrantedToGroup($group)) {
            return true;
        }

        GroupPermission::create([
            'group_id' => $group->getKey(),
            'permission_id' => $this->getKey(),
        ]);
        User::invalidateGroupPermissionsCache();

        return true;
    }

    /**
     * Retire cette permission d'un groupe.
     */
    public function revokeFromGroup(Group $group): bool
    {
        $pivot = GroupPermission::where('group_id', '=', $group->getKey())
            ->where('permission_id', '=', $this->getKey())
            ->first();

        if ($pivot === null || !$pivot->delete()) {
            return false;
        }

        User::invalidateGroupPermissionsCache();
        return true;
    }

    public function isGrantedToGroup(Group $group): bool
    {
        return GroupPermission::where('group_id', '=', $group->getKey())
            ->where('permission_id', '=', $this->getKey())
            ->first() !== null;
    }

    public static function list(array $keys = []): array
    {
        $list = static::table();
        if ($keys) {
            $list = $list->select(...$keys);
        }
        $list = $list->get() ?? [];
        return $list ?? [];
    }
    public function getName(): string
    {
        return (string) $this->getAttribute('name', '');
    }
    /**
     * Format imposé : "ressource.action" (ex: "users.edit", "posts.delete").
     * Centralise le parsing pour ne jamais dupliquer explode('.', ...)
     * ailleurs dans le code.
     */
    public function verb(): ?string
    {
        return self::parseVerb($this->getName());
    }

    public function noun(): ?string
    {
        return self::parseNoun($this->getName());
    }

    public static function parseVerb(string $name): ?string
    {
        $parts = explode('.', $name, 2);
        return $parts[0] !== '' ? $parts[0] : null;
    }

    public static function parseNoun(string $name): ?string
    {
        $parts = explode('.', $name, 2);
        return $parts[1] ?? null;
    }

    /**
     * Valide qu'un nom respecte le format "verbe.nom" (utile côté seeder /
     * formulaire de création de permission, pour éviter les permissions
     * malformées ou les collisions avec les noms d'abilities système).
     */
    public static function isValidName(string $name): bool
    {
        return (bool) preg_match('/^[a-z][a-z0-9_-]*\.[a-z][a-zA-Z0-9_-]*$/', $name);
    }

    /**
     * Regroupe une liste de permissions par verbe : verbe => [nom, nom, ...].
     * Fonction générique réutilisée par toutes les listes ci-dessous plutôt
     * que de dupliquer la boucle de groupage à chaque nouvel utilitaire.
     *
     * @param list<static> $permissions
     * @return array<string, list<string>>
     */
    public static function groupByName(array $permissions): array
    {
        $groups = [];
        foreach ($permissions as $permission) {
            $verb = $permission->verb();
            $noun = $permission->noun();
            if ($verb === null || $noun === null) {
                continue; // permission malformée, ignorée plutôt que de casser l'UI
            }
            $groups[$verb][] = $noun;
        }

        foreach ($groups as $verb => $nouns) {
            sort($groups[$verb]);
        }
        ksort($groups);

        return $groups;
    }
    /**
     * Regroupe une liste de permissions par verbe : verbe => [Permission, Permission, ...].
     * Fonction générique réutilisée par toutes les listes ci-dessous plutôt
     * que de dupliquer la boucle de groupage à chaque nouvel utilitaire.
     *
     * @param list<Permission> $permissions
     * @return array<string, list<Permission>>
     */
    public static function grouped(array $permissions): array
    {
        $grouped = [];

        foreach ($permissions as $permission) {
            $name = $permission->getName();

            // Récupère la partie avant le premier "."
            $type = explode('.', $name, 2)[0];
            $action = explode('.', $name, 2)[1] ?? "-";
            $permission->name = $action;
            $grouped[$type][] = $permission;
        }

        return $grouped;
    }
    /**
     * Overrides individuels (grant/deny) d'un utilisateur, indexés par permission_id.
     *
     * @return array<int, string> permission_id => 'grant'|'deny'
     */
    public static function userOverrides(int|string $userId): array
    {
        $pivots = PermissionUser::where('user_id', '=', $userId)->get();

        $overrides = [];
        foreach ($pivots as $pivot) {
            $overrides[(int) $pivot->getAttribute('permission_id')] = $pivot->getAttribute('type');
        }

        return $overrides;
    }
    /**
     * ownerLevel() mis en cache statiquement, car appelée en boucle par
     * grantableForLevel() sur potentiellement tout le catalogue.
     */
    public function ownerLevel(): ?int
    {
        $key = (int) $this->getKey();

        if (!array_key_exists($key, self::$ownerLevelCache)) {
            self::$ownerLevelCache[$key] = $this->computeOwnerLevel();
        }

        return self::$ownerLevelCache[$key];
    }

    private function computeOwnerLevel(): ?int
    {
        $roleIds = array_map(
            static fn(PermissionRole $pivot): mixed => $pivot->getAttribute('role_id'),
            PermissionRole::where('permission_id', '=', $this->getKey())->get(),
        );

        if ($roleIds === []) {
            return null;
        }

        $levels = array_filter(array_map(
            static fn(mixed $id): ?int => Role::find($id)?->getLevel(),
            $roleIds,
        ), static fn(?int $level): bool => $level !== null);

        return $levels === [] ? null : min($levels);
    }

    public static function forgetOwnerLevelCache(): void
    {
        self::$ownerLevelCache = [];
    }

    public function isGrantableToLevel(int $targetLevel): bool
    {
        $ownerLevel = $this->ownerLevel();

        return $ownerLevel !== null && $ownerLevel <= $targetLevel + 1;
    }

    /**
     * Toutes les permissions du catalogue accordables (en override individuel)
     * à un utilisateur de niveau $targetLevel, selon la règle de cascade
     * d'un seul cran. N'inclut jamais les permissions orphelines (sans rôle
     * propriétaire) ni celles à plus d'un cran d'écart.
     *
     * @return list<static>
     */
    public static function grantableForLevel(int $targetLevel, bool $excludeAlreadyOwnedNatively = true): array
    {
        $result = [];

        foreach (static::all() as $permission) {
            if (!$permission->isGrantableToLevel($targetLevel)) {
                continue;
            }

            // Si la permission appartient déjà nativement à un rôle de ce
            // niveau (ownerLevel <= targetLevel), inutile de proposer un
            // override individuel : le rôle la donne déjà. On ne garde que
            // le cas "un cran au-dessus", sauf si on veut tout montrer.
            if ($excludeAlreadyOwnedNatively && $permission->ownerLevel() <= $targetLevel) {
                continue;
            }

            $result[] = $permission;
        }

        return $result;
    }

    /**
     * Même chose que grantableForLevel(), groupée par verbe : demande initiale.
     *
     * @return array<string, list<string>>
     */
    public static function grantableGroupedForLevel(int $targetLevel, bool $excludeAlreadyOwnedNatively = true): array
    {
        return self::groupByName(self::grantableForLevel($targetLevel, $excludeAlreadyOwnedNatively));
    }
    /**
     * Accorde cette permission directement à un utilisateur (indépendamment de ses rôles).
     */
    public function grantToUser(User $target, bool $checkGrantable = true): bool
    {
        if (
            $this->isSingleAdminOnly()
            && ($target->isSuper() || $target->highestRoleLevel() < User::ADMIN_LEVEL)
        ) {
            return false;
        }

        if ($this->isSuperAdminOnly() && !$target->isSuper()) {
            return false;
        }

        if ($this->isSingleAdminOnly()) {
            return static::table()->transactionOrThrow(function () use ($target): bool {
                static::where('id', '=', $this->getKey())
                    ->lockForUpdateIfSupported()
                    ->first();

                foreach (
                    PermissionUser::where('permission_id', '=', $this->getKey())
                        ->where('type', '=', PermissionUser::TYPE_GRANT)
                        ->get() as $grant
                ) {
                    if ((int) $grant->getAttribute('user_id') !== (int) $target->getKey()) {
                        return false;
                    }
                }

                return $this->setUserOverride($target->getKey(), PermissionUser::TYPE_GRANT);
            });
        }

        if (!$target->isSuper() && ($checkGrantable && !$this->isGrantableToLevel($target->highestRoleLevel()))) {
            return false;
        }

        return $this->setUserOverride($target->getKey(), PermissionUser::TYPE_GRANT);
    }

    /**
     * Refuse explicitement cette permission à un utilisateur, même si un de ses
     * rôles l'accorde. C'est ce qui permet "tous les admins ont X sauf AdminA".
     */
    public function denyToUser(int|string $userId): bool
    {
        return $this->setUserOverride($userId, PermissionUser::TYPE_DENY);
    }

    /**
     * Supprime toute exception individuelle : l'utilisateur retombe sur ce que
     * lui donnent ses rôles.
     */
    public function clearUserOverride(int|string $userId): bool
    {
        $pivot = PermissionUser::where('user_id', '=', $userId)
            ->where('permission_id', '=', $this->getKey())
            ->first();

        if ($pivot === null) {
            return true; // rien à faire, déjà "propre"
        }

        return $pivot->delete();
    }
    private function setUserOverride(int|string $userId, string $type): bool
    {
        $pivot = PermissionUser::where('user_id', '=', $userId)
            ->where('permission_id', '=', $this->getKey())
            ->first();

        if ($pivot !== null) {
            $pivot->setAttribute('type', $type);
            return $pivot->save();
        }

        return (bool) PermissionUser::create([
            'user_id' => $userId,
            'permission_id' => $this->getKey(),
            'type' => $type,
        ]);
    }
}