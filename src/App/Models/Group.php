<?php

declare(strict_types=1);

namespace App\Models;

use Core\Database\Model;
use InvalidArgumentException;
use LogicException;
use Throwable;

/**
 * Groupe d'utilisateurs générique (équipe, communauté, espace de travail...).
 *
 * Les membres sont stockés dans `group_user` (cf. GroupUser). Le propriétaire
 * (`owner_id`) est toujours considéré comme administrateur du groupe, qu'il
 * ait ou non une ligne "admin" dans le pivot.
 * Le créateur (`created_by`) est conservé séparément du propriétaire.
 *
 * La base n'ayant pas de contrainte de clé étrangère avec cascade, la
 * suppression des adhésions est gérée ici (voir delete()).
 *
 * @property int         $id
 * @property string      $name
 * @property string      $slug
 * @property string|null $description
 * @property int|null    $owner_id
 * @property int|null    $created_by
 * @property int         $is_private
 * @property int         $is_leaveable
 * @property int         $is_joinable
 */
final class Group extends Model implements \Core\Realtime\Access\GroupProviderInterface
{
    protected static string $table = 'groups';
    protected static array $hidden = ['password', 'remember_token', 'recovery_token'];

    /** Type FileInterface (setPath('group', 'storage/images/group')). */
    public const IMAGE_TYPE = 'group';
    /** URL publique du dossier des images de groupe (à adapter à votre serveur d'assets). */
    public const IMAGE_URL_BASE = '/dashboard/assets/group-image/';

    /**
     * Nom de fichier stocké : "group{id}.{ext}" (unique par groupe, donc supprimable).
     */
    public static function imageFilename(int $groupId, string $extension): string
    {
        return 'group' . $groupId . '.' . strtolower($extension);
    }

    /**
     * URL de l'image (avec paramètre de version contre le cache "immutable"), ou null.
     */
    public function imageUrl(): string
    {
        $image = trim((string) $this->getAttribute('image', ''));
        return self::IMAGE_URL_BASE . ($image !== '' ? $image : 'default.png');
    }

    // ============================================
    // RECHERCHE
    // ============================================

    public static function findBySlug(string $slug): ?static
    {
        /** @var static|null $group */
        $group = static::where('slug', '=', $slug)->first();

        return $group;
    }

    public static function slugExists(string $slug, ?int $ignoreId = null): bool
    {
        $query = static::where('slug', '=', $slug);

        if ($ignoreId !== null) {
            $query->where('id', '!=', $ignoreId);
        }

        return $query->exists();
    }

    /**
     * Groupes dont l'utilisateur est membre (une seule requête, triés par nom).
     *
     * @return list<static>
     */
    public static function forUser(User|int $user): array
    {
        $userModel = $user instanceof User ? $user : User::find($user);

        if ($userModel !== null && $userModel->isSuper()) {
            return static::allForSystem();
        }

        /** @var list<static> $groups */
        $groups = static::table(static::getTable() . ' as g')
            ->join(GroupUser::getTable() . ' as gu', 'gu.group_id', '=', 'g.id')
            ->where('gu.user_id', '=', self::idOf($user))
            ->select(
                'g.id',
                'g.name',
                'g.slug',
                'g.description',
                'g.image',
                'g.owner_id',
                'g.is_private',
                'g.is_leaveable',
                'g.created_at',
                'g.updated_at',
            )
            ->orderBy('g.name')
            ->get();

        return $groups;
    }

    /**
     * Tous les groupes (accès « système » du super-admin), triés par nom.
     *
     * @return list<static>
     */
    public static function allForSystem(): array
    {
        /** @var list<static> $groups */
        $groups = static::table(static::getTable() . ' as g')
            ->select(
                'g.id',
                'g.name',
                'g.slug',
                'g.description',
                'g.image',
                'g.owner_id',
                'g.is_private',
                'g.is_leaveable',
                'g.created_at',
                'g.updated_at',
            )
            ->orderBy('g.name')
            ->get();

        return $groups;
    }
    /**
     * Groupes possédés par l'utilisateur.
     *
     * @return list<static>
     */
    public static function ownedBy(User|int $user): array
    {
        /** @var list<static> $groups */
        $groups = static::table()
            ->where('owner_id', '=', self::idOf($user))
            ->orderBy('name')
            ->get();

        return $groups;
    }

    /**
     * Groupes publics 
     *
     * @return list<static>
     */
    public static function publicGroups(): array
    {
        /** @var list<static> $groups */
        $groups = static::table()
            ->where('is_private', '=', 0)
            ->orderBy('name')
            ->get();
        return $groups;
    }
    /**
     * Groupes publics (découvrables / rejoignables librement).
     *
     * Renvoie pour chaque groupe :
     *  - ses informations de base (id, name, slug, description, image, flags…)
     *  - le nom du propriétaire (`owner_name`) qui est toujours administrateur
     *  - le nombre de membres (`members`) calculé via sous-requête
     *
     * @return list<static>
     */
    public static function joinableGroups(): array
    {
        $groupTable = static::getTable();
        $groupUserTable = GroupUser::getTable();
        $userTable = User::getTable();

        /** @var list<static> $groups */
        $groups = static::table($groupTable . ' as g')
            ->leftJoin($userTable . ' as u', 'g.owner_id', '=', 'u.id')
            ->where('g.is_private', '=', 0)
            ->where('g.is_joinable', '=', 1)
            ->select(
                'g.id',
                'g.name',
                'g.slug',
                'g.description',
                'g.image',
                'g.owner_id',
                'g.is_private',
                'g.is_leaveable',
                'g.is_joinable',
                'g.created_at',
                'g.updated_at',
                'u.name as owner_name',
            )
            // Sous-requête corrélée : nombre de membres du groupe
            ->selectRaw(
                '(SELECT COUNT(*) FROM ' . $groupUserTable . ' gu WHERE gu.group_id = g.id) as members'
            )
            ->orderBy('g.name')
            ->get();
        return $groups;
    }

    // ============================================
    // CRÉATION / SLUG
    // ============================================

    /**
     * Crée un groupe et, lorsqu'un propriétaire est fourni, l'ajoute comme admin
     * de façon atomique. Le slug est généré depuis le nom s'il n'est pas fourni.
     *
     * @param array<string, mixed> $attributes name (requis), slug, description, is_private
     */
    public static function createWithOwner(User|int|null $owner, array $attributes): ?static
    {
        $name = trim((string) ($attributes['name'] ?? ''));

        if ($name === '') {
            throw new InvalidArgumentException('Le nom du groupe est obligatoire.');
        }

        $ownerId = $owner === null ? null : self::idOf($owner);
        $slug = trim((string) ($attributes['slug'] ?? ''));

        $data = [
            'name' => $name,
            'slug' => $slug !== '' ? $slug : static::generateSlug($name),
            'description' => $attributes['description'] ?? null,
            'owner_id' => $ownerId,
            'created_by' => $attributes['created_by'] ?? null,
            'is_private' => (int) (bool) ($attributes['is_private'] ?? false),
            'is_leaveable' => (int) (bool) ($attributes['is_leaveable'] ?? true),
        ];

        $group = null;
        static::table()->transactionOrThrow(function () use (&$group, $data, $ownerId): void {
            $group = static::create($data);
            if ($ownerId !== null) {
                $group->addMember($ownerId, GroupUser::ROLE_ADMIN);
            }
        });

        return $group;
    }

    /**
     * Génère un slug unique à partir d'un nom ("Équipe Design" => "equipe-design",
     * puis "equipe-design-2" en cas de collision).
     */
    public static function generateSlug(string $name, ?int $ignoreId = null): string
    {
        $base = self::slugify($name);
        $slug = $base;
        $suffix = 2;

        while (static::slugExists($slug, $ignoreId)) {
            $slug = $base . '-' . $suffix;
            $suffix++;
        }

        return $slug;
    }

    private static function slugify(string $value): string
    {
        if (function_exists('transliterator_transliterate')) {
            $value = (string) transliterator_transliterate('Any-Latin; Latin-ASCII; Lower()', $value);
        } else {
            $converted = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
            $value = $converted !== false ? $converted : $value;
        }

        $value = strtolower($value);
        $value = trim((string) preg_replace('/[^a-z0-9]+/', '-', $value), '-');
        $value = trim(substr($value, 0, 100), '-');

        return $value !== '' ? $value : 'groupe';
    }

    // ============================================
    // ÉTAT
    // ============================================

    public function isPrivate(): bool
    {
        return (bool) $this->getAttribute('is_private', false);
    }

    public function isJoinable(): bool
    {
        return (bool) $this->getAttribute('is_joinable', false);
    }
    public function getName(): string
    {
        return (string) $this->getAttribute('name', '');
    }

    public function getSlug(): string
    {
        return (string) $this->getAttribute('slug', '');
    }

    public function ownerId(): ?int
    {
        $ownerId = $this->getAttribute('owner_id');

        return $ownerId === null ? null : (int) $ownerId;
    }

    public function owner(): ?User
    {
        $ownerId = $this->ownerId();

        return $ownerId === null ? null : User::find($ownerId);
    }

    public function isOwnedBy(User|int $user): bool
    {
        $ownerId = $this->ownerId();

        return $ownerId !== null && $ownerId === self::idOf($user);
    }

    // ============================================
    // MEMBRES
    // ============================================

    /**
     * @return list<int>
     */
    public function memberIds(): array
    {
        return GroupUser::userIdsForGroup($this->requireKey());
    }

    /**
     * Utilisateurs membres du groupe, triés par nom.
     *
     * @return list<User>
     */
    public function members(): array
    {
        return $this->usersFromIds($this->memberIds());
    }

    public function membersCount(): int
    {
        return GroupUser::table()->where('group_id', '=', $this->requireKey())->count();
    }

    /**
     * Identifiants des administrateurs : rôle "admin" dans le pivot + propriétaire.
     *
     * @return list<int>
     */
    public function adminIds(): array
    {
        $ids = GroupUser::userIdsForGroup($this->requireKey(), GroupUser::ROLE_ADMIN);
        $ownerId = $this->ownerId();

        if ($ownerId !== null) {
            $ids[] = $ownerId;
        }

        return array_values(array_unique($ids));
    }

    /**
     * @return list<User>
     */
    public function admins(): array
    {
        return $this->usersFromIds($this->adminIds());
    }

    public function membership(User|int $user): ?GroupUser
    {
        return GroupUser::findMembership($this->requireKey(), self::idOf($user));
    }

    public function hasMember(User|int $user): bool
    {
        return $this->membership($user) !== null;
    }

    /**
     * @return list<Permission>
     */
    public function permissions(): array
    {
        return GroupPermission::permissionsForGroups([$this->requireKey()]);
    }

    /**
     * @return list<int>
     */
    public function permissionIds(): array
    {
        return GroupPermission::permissionIdsForGroup($this->requireKey());
    }

    public function grantPermission(Permission $permission): bool
    {
        return $permission->grantToGroup($this);
    }

    public function revokePermission(Permission $permission): bool
    {
        return $permission->revokeFromGroup($this);
    }

    /**
     * Vrai si l'utilisateur est propriétaire ou admin du groupe.
     */
    public function isAdmin(User|int $user): bool
    {
        if ($user instanceof User && $user->isSuper()) {
            return true;
        }
        if ($this->isOwnedBy($user)) {
            return true;
        }

        return $this->membership($user)?->isAdmin() ?? false;
    }
    public function hasAccess(User $user): bool
    {
        return $user->isSuper() || $this->hasMember($user) || $this->isOwnedBy($user);
    }

    public function isSystemAccess(User $user): bool
    {
        return $user->isSuper() && !$this->hasMember($user);
    }
    public function administratorLevel(): int
    {
        $adminIds = $this->adminIds();
        if ($adminIds === []) {
            return User::SUPER_LEVEL;
        }

        $level = User::MEMBER_LEVEL;
        foreach ($adminIds as $adminId) {
            $admin = User::find($adminId);
            if ($admin !== null) {
                $level = max($level, $admin->highestRoleLevel());
            }
        }

        return $level;
    }

    public function canLeave(User|int $user): bool
    {
        if ($this->isOwnedBy($user)) {
            return false;
        }
        if (!(bool) $this->getAttribute('is_leaveable')) {
            return false;
        }

        $userModel = $user instanceof User ? $user : User::find($user);
        return $userModel !== null && $this->hasMember($userModel);
    }

    public function roleOf(User|int $user): ?string
    {
        return $this->membership($user)?->getRole();
    }

    /**
     * Ajoute un membre. Idempotent : si l'utilisateur est déjà membre,
     * son adhésion existante est retournée sans modification de rôle
     * (utiliser changeMemberRole() pour cela).
     */
    public function addMember(User|int $user, string $role = GroupUser::ROLE_MEMBER): GroupUser
    {
        GroupUser::assertValidRole($role);

        $groupId = $this->requireKey();
        $userId = self::idOf($user);

        $existing = GroupUser::findMembership($groupId, $userId);

        if ($existing !== null) {
            return $existing;
        }

        $membership = GroupUser::create([
            'group_id' => $groupId,
            'user_id' => $userId,
            'role_in_group' => $role,
            'joined_at' => date('Y-m-d H:i:s'),
        ]);
        User::invalidateGroupPermissionsCache();

        return $membership;
    }

    /**
     * Retire un membre. Le propriétaire ne peut pas être retiré : il faut
     * d'abord transférer la propriété (transferOwnership()).
     *
     * @return bool true si l'adhésion a été supprimée
     */
    public function removeMember(User|int $user): bool
    {
        if ($this->isOwnedBy($user)) {
            return false;
        }

        $membership = $this->membership($user);
        if ($membership === null || !$membership->delete()) {
            return false;
        }

        User::invalidateGroupPermissionsCache();

        return true;
    }
    /**
     * Retire un membre. Le propriétaire ne peut pas être retiré : il faut
     * d'abord transférer la propriété (transferOwnership()).
     *
     * @return bool true si l'adhésion a été supprimée
     */
    public function leave(User|int $user): bool
    {
        if ($this->isOwnedBy($user)) {
            return false;
        }

        $membership = $this->membership($user);

        if (!$membership->canLeave()) {
            return false;
        }
        if ($membership === null || !$membership->delete()) {
            return false;
        }

        User::invalidateGroupPermissionsCache();

        return true;
    }

    /**
     * Change le rôle d'un membre. Le propriétaire reste toujours admin.
     *
     * @return bool false si l'utilisateur n'est pas membre ou si l'on tente de rétrograder le propriétaire
     */
    public function changeMemberRole(User|int $user, string $role): bool
    {
        GroupUser::assertValidRole($role);

        if ($role !== GroupUser::ROLE_ADMIN && $this->isOwnedBy($user)) {
            return false;
        }

        $membership = $this->membership($user);

        if ($membership === null) {
            return false;
        }

        if ($membership->getRole() === $role) {
            return true;
        }

        return $membership->update(['role_in_group' => $role]);
    }

    /**
     * Transfère la propriété. Le nouveau propriétaire est ajouté au groupe
     * s'il n'en fait pas partie et devient admin ; l'ancien propriétaire reste
     * membre et redevient membre ordinaire.
     */
    public function transferOwnership(User|int $newOwner, bool $withinTransaction = false): bool
    {
        $newOwnerId = self::idOf($newOwner);
        $previousOwnerId = $this->ownerId();

        if ($this->isOwnedBy($newOwnerId)) {
            return true;
        }

        $transfer = function () use ($newOwnerId, $previousOwnerId): void {
            $membership = $this->addMember($newOwnerId, GroupUser::ROLE_ADMIN);

            if (!$membership->isAdmin()) {
                $membership->update(['role_in_group' => GroupUser::ROLE_ADMIN]);
            }

            $this->update(['owner_id' => $newOwnerId]);
            if ($previousOwnerId !== null) {
                $previousMembership = $this->membership($previousOwnerId);
                if ($previousMembership !== null && $previousMembership->isAdmin()) {
                    $previousMembership->update(['role_in_group' => GroupUser::ROLE_MEMBER]);
                }
            }
        };

        if ($withinTransaction) {
            $transfer();
        } else {
            $connection = static::table()->getConnection();
            $connection->beginTransaction();
            try {
                $transfer();
                $connection->commit();
            } catch (Throwable $e) {
                $connection->rollBack();
                throw $e;
            }
        }

        return true;
    }

    public function clearOwner(bool $withinTransaction = false): bool
    {
        $ownerId = $this->ownerId();
        if ($ownerId === null) {
            return true;
        }

        $clear = function () use ($ownerId): void {
            if (!$this->update(['owner_id' => null])) {
                throw new LogicException('Impossible de retirer le propriétaire du groupe.');
            }
            $membership = $this->membership($ownerId);
            if ($membership !== null && $membership->isAdmin()) {
                $membership->update(['role_in_group' => GroupUser::ROLE_MEMBER]);
            }
        };

        if ($withinTransaction) {
            $clear();
        } else {
            $connection = static::table()->getConnection();
            $connection->beginTransaction();
            try {
                $clear();
                $connection->commit();
            } catch (Throwable $exception) {
                $connection->rollBack();
                throw $exception;
            }
        }

        return true;
    }

    /**
     * Supprime le groupe ET toutes ses adhésions (pas de cascade en base).
     */
    public function delete(bool $withinTransaction = false): bool
    {
        if (!$this->exists()) {
            return false;
        }
        $id = $this->getKey();
        if ($withinTransaction) {
            GroupUser::table()->where('group_id', '=', $this->requireKey())->delete();
            GroupPermission::table()->where('group_id', '=', $this->requireKey())->delete();
            User::invalidateGroupPermissionsCache();
            $invitationIds = GroupInvitation::table()->where('group_id', '=', $id)->pluck('id');
            if ($invitationIds !== []) {
                GroupInvitationEmail::table()->whereIn('invitation_id', $invitationIds)->delete();
                GroupInvitationUse::table()->whereIn('invitation_id', $invitationIds)->delete();
            }
            GroupInvitation::table()->where('group_id', '=', $id)->delete();
            GroupJoinRequest::table()->where('group_id', '=', $id)->delete();
            return parent::delete();
        }

        $connection = static::table()->getConnection();
        $connection->beginTransaction();

        try {
            GroupUser::table()->where('group_id', '=', $this->requireKey())->delete();
            GroupPermission::table()->where('group_id', '=', $this->requireKey())->delete();
            User::invalidateGroupPermissionsCache();
            $invitationIds = GroupInvitation::table()->where('group_id', '=', $id)->pluck('id');
            if ($invitationIds !== []) {
                GroupInvitationEmail::table()->whereIn('invitation_id', $invitationIds)->delete();
                GroupInvitationUse::table()->whereIn('invitation_id', $invitationIds)->delete();
            }
            GroupInvitation::table()->where('group_id', '=', $id)->delete();
            GroupJoinRequest::table()->where('group_id', '=', $id)->delete();
            $deleted = parent::delete();
            $connection->commit();
        } catch (Throwable $e) {
            $connection->rollBack();
            throw $e;
        }

        return $deleted;
    }

    // ============================================
    // INTERNE
    // ============================================

    /**
     * @param list<int> $ids
     * @return list<User>
     */
    private function usersFromIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        /** @var list<User> $users */
        $users = User::table()->whereIn('id', $ids)->orderBy('name')->get();

        return $users;
    }

    private function requireKey(): int
    {
        $key = $this->getKey();

        if ($key === null) {
            throw new LogicException("Ce groupe n'est pas encore enregistré en base.");
        }

        return (int) $key;
    }

    private static function idOf(User|int $user): int
    {
        return $user instanceof User ? (int) $user->getKey() : $user;
    }
}
