<?php

declare(strict_types=1);

namespace App\Models;

use Core\Database\Model;
use Core\Database\Paginator;
use Core\Database\ConnectionManager;
use Core\Database\Schema\MySqlSchemaBuilder;
use Core\Database\Schema\PostgresSchemaBuilder;
use Core\Database\Schema\SqliteSchemaBuilder;
use Core\Http\Session\UserSessionInterface;
use Core\Security\Auth\AuthenticatableInterface;
use Core\Security\Authorization\RoleInterface;
use Core\Support\Date as SupportDate;

final class User extends Model implements AuthenticatableInterface
{
    public const SUPER_LEVEL = 100;
    public const SUPER_SLUG = 'super-admin';
    public const ADMIN_LEVEL = 80;
    public const ADMIN_SLUG = 'admin';
    public const MODERATOR_LEVEL = 50;
    public const MODERATOR_SLUG = 'moderator';
    public const MEMBER_LEVEL = 0;
    public const MEMBER_SLUG = 'member';
    /**
     * @var int REST_TIME : Temps à attentdre pour changer le mot de passe en minutes
     */
    private const int REST_TIME = 10;

    /** Nombre max de demandes de réinitialisation sur RESET_THROTTLE_MINUTES. */
    private const int RESET_MAX_ATTEMPTS = 3;
    private const int RESET_THROTTLE_MINUTES = 15;
    public const ONLINE_WINDOW_MINUTES = 5;
    protected static string $table = 'users';
    protected static array $hidden = ['password', 'remember_token', 'recovery_token'];

    /** @var list<Role>|null */
    private ?array $rolesCache = null;

    /** @var array<int, string>|null permission_id => 'grant'|'deny' */
    private ?array $overridesCache = null;
    /** @var array<string, Permission>|null */
    private ?array $groupPermissionsCache = null;
    private ?int $groupPermissionsCacheVersion = null;
    private static int $groupPermissionsVersion = 0;

    public function getAuthIdentifier(): int|string
    {
        return $this->id;
    }

    public function getAuthPassword(): string
    {
        return $this->password;
    }
    public function verifyPassword(string $password): bool
    {
        $hasher = new \Core\Security\Hasher();
        // On vérifie le mot de passe ACTUEL contre le hash stocké, pas le nouveau.
        return $hasher->verify($password, $this->getAuthPassword());
    }
    public function updatePassword(string $password): bool
    {
        $hasher = new \Core\Security\Hasher();
        return $this->update([
            'password' => $hasher->hash($password),
            'password_changed' => SupportDate::now()->format('Y-m-d H:i:s'),
        ]);
    }
    public function canChangePassword(): bool
    {
        if (!is_null($this->password_changed) && !$this->passed(type: 'i', number: self::REST_TIME, entry: 'password_changed')) {
            return false;
        }
        return true;
    }
    public function getEmail(): string
    {
        return $this->email;
    }

    public function getName(): string
    {
        return $this->name;
    }
    public static function findByMail(string $email)
    {
        return static::where('email', '=', $email)->first();
    }
    public static function findByRememberToken(string $remember_token)
    {
        return static::where('remember_token', '=', $remember_token)->first();
    }
    public static function paginate(\Core\Support\Data\Data $body, int|string $user_id): Paginator
    {
        $page = isset($body['page']) ? max(1, (int) $body['page']) : 1;
        $perPage = isset($body['per_page']) ? min(100, max(1, (int) $body['per_page'])) : 10;
        $search = trim((string) ($body['search'] ?? ''));
        $dateFrom = $body['date_from'] ?? null;
        $dateTo = $body['date_to'] ?? null;
        $groupId = isset($body['group_id']) && (int) $body['group_id'] > 0
            ? (int) $body['group_id']
            : null;
        $sortBy = $body['sort_by'] ?? 'id';

        if ($sortBy == 'last_activity') {
            $sortBy = 'last_seen_at';
        }

        // Sécurité : n'autoriser que des colonnes connues pour éviter l'injection SQL
        $allowedSort = ['id', 'name', 'username', 'email', 'last_seen_at', 'created_at', 'is_active'];
        if (!in_array($sortBy, $allowedSort, true)) {
            $sortBy = 'id';
        }
        $sortBy = "u.{$sortBy}";

        $sortDir = strtolower((string) ($body['sort_dir'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';

        // Niveau de l'utilisateur courant — null si aucun rôle
        $level = Role::table(Role::getTable() . ' as r')
            ->leftJoin(RoleUser::getTable() . ' as ru', 'ru.role_id', '=', 'r.id')
            ->where('ru.user_id', '=', $user_id)
            ->selectOne('level');

        $baseQuery = User::table(User::getTable() . ' as u')
            ->leftJoin(RoleUser::getTable() . ' as ru', 'ru.user_id', '=', 'u.id')
            ->leftJoin(Role::getTable() . ' as r', 'ru.role_id', '=', 'r.id')
            ->where('u.id', '!=', $user_id);

        // Filtre de niveau : ne l'appliquer QUE si l'utilisateur courant a un niveau connu.
        // Sinon on ne filtre pas (on retourne les membres plutôt que rien).
        if ($level !== null) {
            $baseQuery->where(function ($q) use ($level) {
                // Inclure les utilisateurs sans rôle (r.level NULL) OU avec un niveau inférieur
                $q->whereNull('r.level')
                    ->orWhere('r.level', '<', $level);
            });
        }

        if ($groupId !== null) {
            $baseQuery->whereExists(static function ($query) use ($groupId): void {
                $query->table(GroupUser::getTable() . ' as group_filter')
                    ->whereColumn('group_filter.user_id', '=', 'u.id')
                    ->where('group_filter.group_id', '=', $groupId);
            });
        }

        if (!empty($body['role']) && $body['role'] !== 'all') {
            $baseQuery->where('r.slug', '=', $body['role']);
        }

        if (isset($body['status']) && is_bool($body['status'])) {
            $baseQuery->where('u.is_active', '=', (int) $body['status']);
        }

        $online = $body['online'] ?? null; // true | false | null
        $threshold = date('Y-m-d H:i:s', time() - self::ONLINE_WINDOW_MINUTES * 60);

        if ($online === true) {
            $baseQuery->where('u.last_seen_at', '>=', $threshold)
                ->where(function ($q) {
                    $q->whereNull('u.force_logout_at')
                        ->orWhereColumn('u.force_logout_at', '<', 'u.last_seen_at');
                });
        } elseif ($online === false) {
            $baseQuery->where(function ($q) use ($threshold) {
                $q->whereNull('u.last_seen_at')
                    ->orWhere('u.last_seen_at', '<', $threshold)
                    ->orWhereColumn('u.force_logout_at', '>=', 'u.last_seen_at');
            });
        }
        $baseQuery->distinct();
        // Sélection + DISTINCT pour éviter les doublons dus aux leftJoin sur les rôles
        $baseQuery = $baseQuery->select(
            'u.id',
            'u.name',
            'u.username',
            'u.email',
            'u.last_seen_at as `last_activity`',
            'u.last_seen_at',
            'u.force_logout_at',
            'u.created_at',
            'u.is_active',
            'u.email_verified_at',
            'u.two_factor_enabled as `uses_tfa`',
            'u.two_factor_method as `tfa_method`',
            'u.profile_image',
            'r.name as role',
            'r.slug as role_slug',
        );

        $query = clone $baseQuery;

        if ($search !== '') {
            $query->where(function (\Core\Database\QueryBuilder $q) use ($search) {
                $q->search([
                    'u.name',
                    'u.username',
                    'u.email',
                    'r.name',
                    'r.description'
                ], $search);
            });
        }

        if ($dateFrom) {
            $query->where('u.created_at', '>=', $dateFrom . ' 00:00:00');
        }

        if ($dateTo) {
            $query->where('u.created_at', '<=', $dateTo . ' 23:59:59');
        }

        $query->orderBy($sortBy, $sortDir)->orderBy('u.id', 'asc');

        return $query->paginate($page, $perPage);
    }

    public function isTwoFactorEnabled(): bool
    {
        return (bool) $this->getAttribute('two_factor_enabled', false);
    }
    public function isEmailVerified(): bool
    {
        return (bool) $this->getAttribute('email_verified_at', false);
    }
    public function toggleTwoFactor(): bool
    {
        $actualVal = (bool) $this->two_factor_enabled;
        $this->setAttribute('two_factor_enabled', (int) !$actualVal);
        $this->save();
        return (bool) !$actualVal;
    }
    public function isTwoFactorMethod(string $method): bool
    {
        return $this->two_factor_method === $method;
    }
    public function getTwoFactorMethod(): ?string
    {
        return $this->getAttribute('two_factor_method', 'totp');
    }
    public function isLocked(): bool
    {
        $lockedUntil = $this->getAttribute('locked_until');

        return $lockedUntil !== null && strtotime((string) $lockedUntil) > time();
    }
    public function is_active()
    {
        return (bool) $this->getAttribute('is_active');
    }
    public function isOnline(int $minutes = self::ONLINE_WINDOW_MINUTES): bool
    {
        $seen = $this->getAttribute('last_seen_at');
        if ($seen === null || strtotime((string) $seen) < time() - $minutes * 60) {
            return false;
        }
        $cut = $this->getAttribute('force_logout_at');

        // Déconnecté de force après la dernière activité => hors ligne immédiatement.
        return $cut === null || strtotime((string) $cut) < strtotime((string) $seen);
    }

    /**
     * Déconnecte l'utilisateur de tous ses appareils, avec effet immédiat.
     * Remplace les appels à revokeSessions() (bug #1) dans activate(),
     * resetPasswordWith(), un futur bouton admin « déconnecter cet utilisateur », etc.
     */
    public function forceLogout(string $reason = UserSession::REASON_ADMIN, ?int $by = null): int
    {
        $this->update(['force_logout_at' => date('Y-m-d H:i:s')]);

        return UserSession::revokeAllFor((int) $this->getKey(), null, $reason, $by);
    }

    // Bug #1 : corrige la comparaison de type.
    public function revokeSessions(?UserSessionInterface $except = null, string $reason = UserSessionInterface::REASON_USER_REVOKED): int
    {
        return UserSession::revokeAllFor(
            (int) $this->getKey(),
            $except?->user_id === null ? null : (int) $except->user_id,
            $reason,
        );
    }

    public function logout(?UserSessionInterface $session = null): void
    {
        $session === null
            ? $this->revokeSessions(null, UserSession::REASON_LOGOUT)
            : $session->revoke(UserSession::REASON_LOGOUT);
        // Plus de LoginLog::closeActiveSession() : l'état est dans user_sessions.
    }

    public function incrementFailedAttempts(int $maxAttempts = 5, int $lockMinutes = 15): void
    {
        $attempts = ((int) $this->getAttribute('failed_login_attempts', 0)) + 1;
        $this->setAttribute('failed_login_attempts', $attempts);
        $this->setAttribute('last_failed_login_at', date('Y-m-d H:i:s'));
        if ($attempts >= $maxAttempts) {
            $this->setAttribute('locked_until', date('Y-m-d H:i:s', time() + $lockMinutes * 60));
        }
        $this->save();
    }
    public function activate(bool $activate = true): bool
    {
        $this->setAttribute('is_active', (int) $activate);
        if ($activate) {
            $this->setAttribute('recovery_expires_at', null);
            $this->setAttribute('recovery_token', null);
            $this->setAttribute('can_recover', 1);
        }
        return $this->save();
    }

    public function lockedRemainingSeconds(): int
    {
        $lockedUntil = $this->getAttribute('locked_until');

        if ($lockedUntil === null) {
            return 0;
        }

        return max(0, strtotime((string) $lockedUntil) - time());
    }
    public function resetFailedAttempts(): void
    {
        $this->setAttribute('failed_login_attempts', 0);
        $this->setAttribute('locked_until', null);
        $this->save();
    }
    public function recordSuccessfulLogin(string $ip): void
    {
        $now = date('Y-m-d H:i:s');
        $this->setAttribute('last_login_at', $now);
        $this->setAttribute('last_login_ip', $ip);
        $this->setAttribute('last_seen_at', $now);
        $this->save();
    }
    public function recoveryToken(): ?string
    {
        return $this->getAttribute('recovery_token');
    }
    public function recoveryTtl(): int
    {
        $recoveryTtl = $this->getAttribute('recovery_expires_at');

        if ($recoveryTtl === null) {
            return 0;
        }

        return max(0, strtotime((string) $recoveryTtl) - time());
    }

    // ============================================
    // SESSIONS (alias vers UserSession)
    // ============================================

    /**
     * Sessions actives de l'utilisateur (« vos appareils connectés »).
     *
     * @return list<UserSession>
     */
    public function sessions(): array
    {
        return UserSession::activeFor((int) $this->getKey());
    }

    public function sessionsCount(): int
    {
        return UserSession::countActiveFor((int) $this->getKey());
    }

    /**
     * Ouvre une session et retourne [jeton en clair, modèle].
     * Le jeton en clair est à placer dans le cookie ; il n'est pas récupérable ensuite.
     *
     * @return array{0: string, 1: UserSession}
     */
    public function startSession(
        ?string $ip = null,
        ?string $userAgent = null,
        int $ttlMinutes = UserSession::DEFAULT_TTL_MINUTES
    ): array {
        return UserSession::start((int) $this->getKey(), $ip, $userAgent, $ttlMinutes);
    }

    // ============================================
    // RÉINITIALISATION DE MOT DE PASSE (alias vers PasswordReset)
    // ============================================

    /**
     * Trop de demandes de réinitialisation sur la fenêtre récente ?
     */
    public function isResetThrottled(): bool
    {
        return PasswordReset::isThrottled(
            (int) $this->getKey(),
            self::RESET_MAX_ATTEMPTS,
            self::RESET_THROTTLE_MINUTES
        );
    }

    /**
     * Émet un jeton de réinitialisation et retourne [jeton en clair, modèle],
     * ou null si l'utilisateur est throttlé.
     *
     * @return string code
     */
    public function requestPasswordReset(
        ?string $ip = null,
        int $ttlMinutes = PasswordReset::DEFAULT_TTL_MINUTES
    ): ?string {
        if ($this->isResetThrottled()) {
            return null;
        }

        return PasswordReset::issue((int) $this->getKey(), $ip, $ttlMinutes);
    }

    /**
     * Consomme un jeton et applique le nouveau mot de passe.
     *
     * Enchaîne les garde-fous dans l'ordre : le jeton doit être valide ET
     * appartenir à CET utilisateur, le délai minimum entre deux changements
     * doit être écoulé. En cas de succès, le jeton est consommé, les autres
     * demandes en cours sont invalidées et toutes les sessions sont révoquées
     * (un mot de passe changé doit déconnecter les appareils existants).
     */
    public function resetPasswordWith(string $newPassword): bool
    {
        $reset = PasswordReset::getLastOne($this->getKey());

        if ($reset === null) {
            return false;
        }

        if (!$this->canChangePassword() || !$this->updatePassword($newPassword)) {
            return false;
        }

        $reset->markAsUsed();
        PasswordReset::invalidateAllFor((int) $this->getKey());
        $this->revokeSessions();
        $this->resetFailedAttempts();

        return true;
    }

    /**
     * Vrai si $this peut accorder $permission à $target (grantToUser).
     * Combine : hiérarchie stricte (outranks, ou super-admin) + règle de
     * cascade d'un seul cran (isGrantableToLevel), équivalent direct de
     * l'ability Gate 'grant-permission-to-user' sans passer par Gate.
     */
    public function canGrantToUser(self $target, Permission $permission): bool
    {
        if (
            $permission->isSingleAdminOnly()
            && ($target->isSuper() || $target->highestRoleLevel() < self::ADMIN_LEVEL)
        ) {
            return false;
        }

        if ($this->hasRole(self::SUPER_SLUG)) {
            return true;
        }

        if (!$this->outranks($target)) {
            return false;
        }

        return $permission->isGrantableToLevel($target->highestRoleLevel());
    }

    /**
     * Vrai si $this peut refuser $permission à $target (denyToUser).
     * Contrairement au grant, pas de règle de cascade — refuser ne fait
     * jamais courir de risque d'escalade.
     */
    public function canDenyToUser(self $target, Permission $permission): bool
    {
        if ($this->hasRole(self::SUPER_SLUG)) {
            return true;
        }

        return $this->outranks($target);
    }
    public function hasRole(string $slug): bool
    {
        foreach ($this->roles() as $role) {
            if ($role->getSlug() === $slug) {
                return true;
            }
        }

        return false;
    }
    public function isSuper(): bool
    {
        return $this->hasRole(User::SUPER_SLUG);
    }
    /**
     * Toutes les permissions réellement actives pour cet utilisateur (noms),
     * une fois les rôles, groupes et exceptions individuelles fusionnés.
     * Utile pour un écran d'admin ("cet utilisateur peut faire quoi ?").
     *
     * @return list<string|int|Permission>
     */
    /**
     * Toutes les permissions réellement actives pour cet utilisateur.
     * Un super-admin obtient toutes les permissions existantes, sans tenir
     * compte des rôles ni des overrides (cohérent avec hasPermission()).
     *
     * @return list<string|int|Permission>
     */
    public function effectivePermissions(string $to = ""): array
    {
        if ($this->isSuper()) {
            $permissions = array_values(Permission::all());
        } else {
            $permissions = $this->computeEffectivePermissions();
        }

        return match ($to) {
            "ids" => array_map(
                static fn(Permission $permission): int => $permission->getKey(),
                $permissions
            ),
            "string" => array_map(
                static fn(Permission $permission): string => $permission->getName(),
                $permissions
            ),
            default => $permissions
        };
    }

    /**
     * Fusion des permissions des rôles et groupes avec les overrides individuels.
     *
     * @return list<Permission>
     */
    private function computeEffectivePermissions(): array
    {
        $permissions = [];

        // 1. Permissions issues des rôles
        foreach ($this->roles() as $role) {
            foreach ($role->permissions() as $permission) {
                $permissions[$permission->getName()] = $permission;
            }
        }

        // 2. Permissions accordées par les groupes
        foreach ($this->groupPermissions() as $name => $permission) {
            $permissions[$name] = $permission;
        }

        // 3. Overrides individuels
        $overrides = $this->userOverrideNames();
        foreach ($overrides as $name => $type) {
            if ($type === PermissionUser::TYPE_DENY) {
                unset($permissions[$name]);
            } elseif (!isset($permissions[$name])) {
                $permission = Permission::findByName($name);

                if ($permission !== null) {
                    $permissions[$name] = $permission;
                }
            }
        }

        $isAdministrator = $this->highestRoleLevel() >= self::ADMIN_LEVEL;

        return array_values(array_filter(
            $permissions,
            static fn(Permission $permission): bool => !$permission->isSuperAdminOnly()
                && (
                    !$permission->isSingleAdminOnly()
                    || (
                        $isAdministrator
                        && ($overrides[$permission->getName()] ?? null) === PermissionUser::TYPE_GRANT
                    )
                )
        ));
    }
    /**
     * Permissions que $this pourrait accorder en override individuel à
     * $target (respecte la cascade). Ne vérifie PAS que $this a le droit
     * hiérarchique d'agir sur $target (cf. outranks() / canGrantToUser()
     * pour ça) — c'est une liste de "quoi est éligible", pas "qui peut agir".
     *
     * @return array<string, list<string>>
     */
    public function grantablePermissions(): array
    {
        return Permission::grantableGroupedForLevel($this->highestRoleLevel());
    }
    /**
     * Overrides individuels de l'utilisateur, indexés par NOM de permission
     * (plutôt que par id, plus pratique à fusionner avec les noms de rôle).
     *
     * @return array<string, string> nom => 'grant'|'deny'
     */
    private function userOverrideNames(): array
    {
        $overrides = Permission::userOverrides($this->getKey());

        if ($overrides === []) {
            return [];
        }

        $result = [];
        foreach ($overrides as $permissionId => $type) {
            $permission = Permission::find($permissionId);
            if ($permission !== null) {
                $result[$permission->getName()] = $type;
            }
        }

        return $result;
    }

    /**
     * Permissions accordées par tous les groupes auxquels l'utilisateur appartient.
     *
     * @return array<string, Permission>
     */
    private function groupPermissions(): array
    {
        if (
            $this->groupPermissionsCache === null
            || $this->groupPermissionsCacheVersion !== self::$groupPermissionsVersion
        ) {
            $this->groupPermissionsCache = [];
            foreach (GroupPermission::permissionsForGroups($this->groupIds()) as $permission) {
                $this->groupPermissionsCache[$permission->getName()] = $permission;
            }
            $this->groupPermissionsCacheVersion = self::$groupPermissionsVersion;
        }

        return $this->groupPermissionsCache;
    }

    public static function invalidateGroupPermissionsCache(): void
    {
        self::$groupPermissionsVersion++;
    }
    /**
     * Rôles attribués à cet utilisateur (du plus élevé au plus bas niveau).
     * Mis en cache sur l'instance : un seul appel à Role::forUser() par requête HTTP.
     *
     * @return list<Role>
     */
    public function roles(): array
    {
        if ($this->rolesCache === null) {
            $this->rolesCache = Role::forUser($this->getKey());
        }

        return $this->rolesCache;
    }

    /**
     * Overrides individuels de permission, mis en cache sur l'instance.
     *
     * @return array<int, string>
     */
    private function permissionOverrides(): array
    {
        if ($this->overridesCache === null) {
            $this->overridesCache = Permission::userOverrides($this->getKey());
        }

        return $this->overridesCache;
    }

    /**
     * Invalide les caches rôles/permissions de l'instance. À appeler après
     * assignRole(), removeRole(), ou toute modification des overrides de
     * permission de cet utilisateur, pour ne pas servir une donnée périmée.
     */
    public function forgetAuthorizationCache(): void
    {
        $this->rolesCache = null;
        $this->overridesCache = null;
        $this->groupPermissionsCache = null;
        $this->groupPermissionsCacheVersion = null;
    }

    public function hasPermission(string $permissionName): bool
    {
        if ($this->isSuper())
            return true;
        if (Permission::isSuperAdminOnlyName($permissionName)) {
            return false;
        }
        $permission = Permission::findByName($permissionName);
        if ($permission === null) {
            return false;
        }

        $overrides = $this->permissionOverrides();
        $override = $overrides[$permission->getKey()] ?? null;

        if ($permission->isSingleAdminOnly()) {
            return $this->highestRoleLevel() >= self::ADMIN_LEVEL
                && $override === PermissionUser::TYPE_GRANT;
        }

        if ($override === PermissionUser::TYPE_DENY) {
            return false;
        }

        if ($override === PermissionUser::TYPE_GRANT) {
            return true;
        }

        if (isset($this->groupPermissions()[$permissionName])) {
            return true;
        }

        foreach ($this->roles() as $role) {
            if ($role->hasPermission($permissionName)) {
                return true;
            }
        }

        return false;
    }

    public function assignRole(RoleInterface $role): bool
    {
        $result = $role->assignTo($this->getKey());
        $this->forgetAuthorizationCache();
        return $result;
    }

    public function removeRole(RoleInterface $role): bool
    {
        $result = $role->removeFrom($this->getKey());
        $this->forgetAuthorizationCache();
        return $result;
    }

    /**
     * Niveau hiérarchique le plus élevé parmi les rôles de l'utilisateur.
     * Utile pour "on ne peut pas modifier un utilisateur de niveau supérieur au sien".
     */
    public function highestRoleLevel(): int
    {
        $roles = $this->roles();

        if ($roles === []) {
            return 0;
        }

        return $roles[0]->getLevel(); // déjà trié desc par Role::forUser()
    }
    /**
     * Rôle de plus haut niveau de l'utilisateur, en une seule requête
     * (Role::highestForUser()) — ne passe pas par roles(), qui charge et trie
     * tous les rôles en PHP.
     */
    public function highestRole(): ?Role
    {
        return Role::highestForUser($this->getKey());
    }

    /**
     * Vrai si l'utilisateur possède au moins un des rôles donnés.
     *
     * @param list<string> $slugs
     */
    public function hasAnyRole(array $slugs): bool
    {
        foreach ($slugs as $slug) {
            if ($this->hasRole($slug)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Vrai si l'utilisateur possède TOUS les rôles donnés.
     *
     * @param list<string> $slugs
     */
    public function hasAllRoles(array $slugs): bool
    {
        foreach ($slugs as $slug) {
            if (!$this->hasRole($slug)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Slugs de tous les rôles de l'utilisateur.
     *@param bool $withId
     * @return list<string|[id,slug]>
     */
    public function roleSlugs(bool $withId = false): array
    {
        return array_map(static fn(Role $role): string|array => $withId ? ['id' => $role->getKey(), 'slug' => $role->getSlug()] : $role->getSlug(), $this->roles());
    }
    /**
     * Vrai si le niveau hiérarchique le plus élevé de l'utilisateur atteint
     * (ou dépasse) $level. Suppose une échelle où un niveau plus élevé = plus
     * de privilèges (cohérent avec highestRoleLevel() / tri desc de Role::forUser()).
     */
    public function hasMinimumLevel(int $level): bool
    {
        return $this->highestRoleLevel() >= $level;
    }

    /**
     * Vrai si l'utilisateur peut agir sur $target : niveau strictement
     * supérieur, ou égal si $allowEqual est vrai. Évite qu'un utilisateur
     * modifie ou supprime un compte de rang égal ou supérieur au sien.
     */
    public function outranks(self $target, bool $allowEqual = false): bool
    {
        $mine = $this->highestRoleLevel();
        $theirs = $target->highestRoleLevel();

        return $allowEqual ? $mine >= $theirs : $mine > $theirs;
    }

    /**
     * Vrai si l'utilisateur possède au moins une des permissions données.
     *
     * @param list<string> $permissionNames
     */
    public function hasAnyPermission(array $permissionNames): bool
    {
        foreach ($permissionNames as $name) {
            if ($this->hasPermission($name)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Vrai si l'utilisateur possède TOUTES les permissions données.
     *
     * @param list<string> $permissionNames
     */
    public function hasAllPermissions(array $permissionNames): bool
    {
        if ($this->hasRole(self::SUPER_SLUG)) {
            return true;
        }
        foreach ($permissionNames as $name) {
            if (!$this->hasPermission($name)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Vrai si l'utilisateur n'a aucun rôle assigné.
     */
    public function hasNoRole(): bool
    {
        return $this->roles() === [];
    }

    // ============================================
    // GROUPES (alias vers Group / GroupUser)
    // ============================================

    /**
     * Groupes dont l'utilisateur est membre, triés par nom.
     *
     * @return list<Group>
     */
    public function groups(): array
    {
        return Group::forUser($this);
    }

    /**
     * Slugs de tous les rôles de l'utilisateur.
     *
     * @return list<string>
     */
    public function groupSlugs(): array
    {
        return array_map(static fn(Group $group): string => $group->getSlug(), $this->groups());
    }

    /**
     * @return list<int>
     */
    public function groupIds(): array
    {
        return GroupUser::groupIdsForUser((int) $this->getKey());
    }

    public function groupsCount(): int
    {
        return GroupUser::table()->where('user_id', '=', (int) $this->getKey())->count();
    }

    /**
     * Groupes créés / possédés par l'utilisateur.
     *
     * @return list<Group>
     */
    public function ownedGroups(): array
    {
        return Group::ownedBy($this);
    }

    /**
     * Crée un groupe dont l'utilisateur est propriétaire et admin.
     *
     * @param array<string, mixed> $attributes name (requis), slug, description, is_private
     */
    public function createGroup(array $attributes): Group
    {
        return Group::createWithOwner($this, $attributes);
    }

    public function belongsToGroup(Group|int $group): bool
    {
        return GroupUser::findMembership($this->groupIdOf($group), (int) $this->getKey()) !== null;
    }

    /**
     * Rôle de l'utilisateur dans le groupe ('member', 'admin'), ou null s'il n'en est pas membre.
     */
    public function groupRole(Group|int $group): ?string
    {
        return GroupUser::findMembership($this->groupIdOf($group), (int) $this->getKey())?->getRole();
    }

    public function isGroupOwner(Group|int $group): bool
    {
        $group = $this->resolveGroup($group);

        return $group !== null && $group->isOwnedBy($this);
    }

    /**
     * Vrai si l'utilisateur est propriétaire ou admin de ce groupe.
     */
    public function isGroupAdmin(Group|int $group): bool
    {
        $group = $this->resolveGroup($group);

        return $group !== null && $group->isAdmin($this);
    }

    /**
     * Peut gérer le groupe (l'éditer, gérer ses membres) : admin du groupe,
     * ou détenteur de la permission applicative 'groups.manage' (les
     * super-admins l'ont d'office via hasPermission()).
     *
     * La permission 'groups.manage' doit exister en base pour être attribuable ;
     * tant qu'elle n'existe pas, seuls les admins du groupe et les super-admins passent.
     */
    public function canManageGroup(Group|int $group): bool
    {
        return $this->isGroupAdmin($group) || $this->hasPermission('groups.manage');
    }

    /**
     * Un utilisateur peut rejoindre librement un groupe public dont il n'est pas déjà membre.
     */
    public function canJoinGroup(Group $group): bool
    {
        return !$group->isPrivate() && !$this->belongsToGroup($group);
    }

    /**
     * Rejoint un groupe public. Retourne null si le groupe est privé
     * (l'ajout doit alors passer par Group::addMember() côté admin).
     * Idempotent : retourne l'adhésion existante si déjà membre.
     */
    public function joinGroup(Group $group): ?GroupUser
    {
        if ($group->isPrivate()) {
            return null;
        }

        return $group->addMember($this);
    }

    /**
     * Quitte un groupe dont l'utilisateur est membre. Le propriétaire doit
     * d'abord transférer sa propriété.
     */
    public function leaveGroup(Group|int $group): bool
    {
        $group = $this->resolveGroup($group);

        return $group !== null && $group->canLeave($this) && $group->leave($this);
    }

    /**
     * Vrai si les deux utilisateurs sont membres d'au moins un groupe commun.
     */
    public function sharesGroupWith(self $other): bool
    {
        return array_intersect($this->groupIds(), $other->groupIds()) !== [];
    }

    /**
     * Retire l'utilisateur de tous ses groupes et libère les groupes qu'il
     * possédait (owner_id => null, le groupe survit). À appeler avant la
     * suppression du compte, la base n'ayant pas de cascade.
     */
    public function detachFromAllGroups(): void
    {
        $id = (int) $this->getKey();

        GroupUser::table()->where('user_id', '=', $id)->delete();
        self::invalidateGroupPermissionsCache();
        Group::table()->where('owner_id', '=', $id)->update(['owner_id' => null]);
        Group::table()->where('created_by', '=', $id)->update(['created_by' => null]);
    }

    public function deletePermanently(): bool
    {
        $id = (int) $this->getKey();
        $this->detachFromAllGroups();

        $userTables = [
            'role_user',
            'permission_user',
            'user_sessions',
            'user_two_factor_auth',
            'verifications',
            'password_resets',
            'notification_receivers',
            'conversation_user',
            'group_join_requests',
            'group_invitation_uses',
        ];
        $connection = app()->get(ConnectionManager::class)->connection();
        $driver = $connection->getPdo()->getAttribute(\PDO::ATTR_DRIVER_NAME);
        $schema = match ($driver) {
            'mysql' => new MySqlSchemaBuilder($connection),
            'pgsql' => new PostgresSchemaBuilder($connection),
            'sqlite' => new SqliteSchemaBuilder($connection),
            default => throw new \RuntimeException("Pilote de base de données non supporté : {$driver}"),
        };
        if ($schema->hasTable('social_identities')) {
            $userTables[] = 'social_identities';
        }

        foreach ($userTables as $table) {
            static::table($table)->where('user_id', '=', $id)->delete();
        }
        static::table('notification_audiences')
            ->where('audience_type', '=', Audience::USER)
            ->where('audience_id', '=', $id)
            ->delete();

        foreach (
            [
                'activity_logs' => 'user_id',
                'login_logs' => 'user_id',
                'notifications' => 'created_by',
                'conversations' => 'created_by',
                'group_invitations' => 'created_by',
                'group_join_requests' => 'reviewed_by',
            ] as $table => $column
        ) {
            static::table($table)->where($column, '=', $id)->update([$column => null]);
        }

        return $this->forceDelete();
    }

    private function resolveGroup(Group|int $group): ?Group
    {
        return $group instanceof Group ? $group : Group::find($group);
    }

    private function groupIdOf(Group|int $group): int
    {
        return $group instanceof Group ? (int) $group->getKey() : $group;
    }
}
