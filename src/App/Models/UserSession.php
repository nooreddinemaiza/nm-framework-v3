<?php

declare(strict_types=1);

namespace App\Models;

use Core\Database\Model;
use Core\Database\QueryBuilder;
use Core\Http\Session\UserSessionInterface;
use Core\Security\Auth\AuthenticatableInterface;

/**
 * Session utilisateur persistée (remember-me, sessions multi-appareils,
 * révocation à distance).
 *
 * Comme pour PasswordReset, seul le hash SHA-256 du jeton est stocké :
 * la valeur en clair ne vit que dans le cookie du client.
 *
 * @property int         $id
 * @property int         $user_id
 * @property string      $token_hash
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property string      $created_at
 * @property string      $last_activity_at
 * @property string      $expires_at
 * @property string|null $revoked_at
 */
final class UserSession extends Model implements UserSessionInterface
{
    protected static string $table = 'user_sessions';

    protected static string $primaryKey = 'id';

    /**
     * La table n'a PAS de colonne `updated_at` (la migration déclare
     * created_at / last_activity_at / expires_at à la main). On désactive donc
     * la gestion automatique, sinon chaque save() tenterait d'écrire
     * updated_at et ferait échouer la requête. `created_at` est renseigné
     * explicitement dans start().
     */
    protected static bool $timestamps = false;

    protected static bool $softDeletes = false;

    /** @var list<string> */
    protected static array $hidden = ['token_hash'];

    /** Durée de vie par défaut d'une session, en minutes (30 jours). */
    public const DEFAULT_TTL_MINUTES = 43200;

    private const TOKEN_BYTES = 32;

    private const USER_AGENT_MAX_LENGTH = 512;

    // ============================================
    // CRÉATION
    // ============================================
    public const REASON_LOGOUT = 'logout';
    public const REASON_USER_REVOKED = 'user_revoked';
    public const REASON_ADMIN = 'admin';
    public const REASON_PASSWORD_CHANGED = 'password_changed';
    public const REASON_DEACTIVATED = 'account_deactivated';
    public const REASON_SECURITY = 'security';
    public const REASON_ROTATED = 'rotated';
    // start() : ajouter public_id, infos d'appareil, is_remembered
    public static function start(
        int $userId,
        ?string $ip = null,
        ?string $userAgent = null,
        int $ttlMinutes = self::DEFAULT_TTL_MINUTES,
        bool $remembered = false,
    ): array {
        $plainToken = self::generateToken();
        $now = time();
        $device = \Core\Support\DeviceParser::parse($userAgent); // à écrire : [name, type, browser, platform]

        $session = static::create([
            'public_id' => self::generatePublicId(),
            'user_id' => $userId,
            'token_hash' => self::hashToken($plainToken),
            'ip_address' => $ip,
            'last_ip_address' => $ip,
            'user_agent' => $userAgent === null ? null : mb_substr($userAgent, 0, self::USER_AGENT_MAX_LENGTH),
            'device_name' => $device['name'],
            'device_type' => $device['type'],
            'browser' => $device['browser'],
            'platform' => $device['platform'],
            'is_remembered' => (int) $remembered,
            'created_at' => date('Y-m-d H:i:s', $now),
            'last_activity_at' => date('Y-m-d H:i:s', $now),
            'expires_at' => date('Y-m-d H:i:s', $now + $ttlMinutes * 60),
            'revoked_at' => null,
        ]);

        return [$plainToken, $session];
    }
    /**
     * Rotation du jeton remember-me : révoque l'ancienne ligne (raison « rotated »)
     * puis en ouvre une nouvelle. La révocation est un UPDATE conditionnel :
     * si deux requêtes présentent le même jeton, une seule obtient « 1 ligne
     * modifiée » et continue ; l'autre reçoit null.
     */
    public static function rotate(string $oldPlainToken, int $ttlMinutes = self::DEFAULT_TTL_MINUTES): ?string
    {
        $old = static::findValid($oldPlainToken);

        if ($old === null) {
            return null;
        }

        $claimed = static::where(static::getPrimaryKey(), '=', $old->getKey())
            ->whereNull('revoked_at')
            ->update([
                'revoked_at' => date('Y-m-d H:i:s'),
                'revoked_reason' => self::REASON_ROTATED,
            ]);

        if ($claimed === 0) {
            return null; // déjà tourné par une requête concurrente
        }

        [$newToken] = static::start(
            (int) $old->getAttribute('user_id'),
            $old->getAttribute('last_ip_address') ?? $old->getAttribute('ip_address'),
            $old->getAttribute('user_agent'),
            $ttlMinutes,
            remembered: true,
        );

        return $newToken;
    }
    public static function generatePublicId(): string
    {
        return bin2hex(random_bytes(16)); // 32 car. ; remplacez par un ULID si vous en avez un
    }

    /**
     * Valide aussi contre users.force_logout_at : toute session créée avant
     * cette date est morte, même si sa ligne n'est pas (encore) marquée révoquée.
     */
    public function isValidFor(User $user): bool
    {
        if (!$this->isValid()) {
            return false;
        }
        $cut = $user->getAttribute('force_logout_at');

        return $cut === null
            || strtotime((string) $this->getAttribute('created_at')) >= strtotime((string) $cut);
    }

    /**
     * Heartbeat throttlé : met à jour la session ET users.last_seen_at.
     * À appeler à chaque requête authentifiée (1 écriture / minute max).
     */
    public function touch(?string $ip = null, int $throttleSeconds = 60): bool
    {
        if (!$this->exists() || $this->idleSeconds() < $throttleSeconds) {
            return false;
        }
        $now = date('Y-m-d H:i:s');

        User::table()->where('id', '=', $this->getAttribute('user_id'))
            ->update(['last_seen_at' => $now]);

        return $this->update([
            'last_activity_at' => $now,
            'last_ip_address' => $ip ?? $this->getAttribute('last_ip_address'),
        ]);
    }

    public function revoke(string $reason = self::REASON_LOGOUT, ?int $by = null): bool
    {
        if (!$this->exists() || $this->isRevoked()) {
            return false;
        }

        return $this->update([
            'revoked_at' => date('Y-m-d H:i:s'),
            'revoked_reason' => $reason,
            'revoked_by' => $by,
        ]);
    }

    public static function revokeAllFor(
        int $userId,
        ?int $exceptSessionId = null,
        string $reason = self::REASON_USER_REVOKED,
        ?int $by = null,
    ): int {
        $query = static::where('user_id', '=', $userId)->whereNull('revoked_at');
        if ($exceptSessionId !== null) {
            $query->where(static::getPrimaryKey(), '!=', $exceptSessionId);
        }

        return $query->update([
            'revoked_at' => date('Y-m-d H:i:s'),
            'revoked_reason' => $reason,
            'revoked_by' => $by,
        ]);
    }

    /**
     * Révocation ciblée par public_id : UNE requête, bornée à l'utilisateur,
     * sans passer par listActiveDevices(). Remplace la logique de DevicesController::revoke.
     */
    public static function revokeByPublicId(
        int $userId,
        string $publicId,
        int $exceptSessionId,
        string $reason = self::REASON_USER_REVOKED,
        ?int $by = null,
    ): int {
        return static::where('user_id', '=', $userId)
            ->where('public_id', '=', $publicId)
            ->where(static::getPrimaryKey(), '!=', $exceptSessionId)
            ->whereNull('revoked_at')
            ->update([
                'revoked_at' => date('Y-m-d H:i:s'),
                'revoked_reason' => $reason,
                'revoked_by' => $by,
            ]);
    }

    // Bug #2 : une sélection vide ne doit JAMAIS signifier « tout ».
    public static function revokeTheseFor(int $userId, array $publicIds, int $exceptSessionId): int
    {
        if ($publicIds === []) {
            return 0;
        }

        return static::where('user_id', '=', $userId)
            ->whereNull('revoked_at')
            ->whereIn('public_id', $publicIds)
            ->where(static::getPrimaryKey(), '!=', $exceptSessionId)
            ->update([
                'revoked_at' => date('Y-m-d H:i:s'),
                'revoked_reason' => self::REASON_USER_REVOKED,
            ]);
    }

    // Bug #3 : on ne supprime que l'historique (révoqué ou expiré), jamais une session vivante.
    public static function removeTheseFor(int $userId, array $publicIds): int
    {
        if ($publicIds === []) {
            return 0;
        }

        return static::where('user_id', '=', $userId)
            ->whereIn('public_id', $publicIds)
            ->where(function ($q): void {
                $q->whereNotNull('revoked_at')
                    ->orWhere('expires_at', '<=', date('Y-m-d H:i:s'));
            })
            ->delete();
    }

    // Bug #5
    public static function purge(int $keepDays = 30): int
    {
        $limit = date('Y-m-d H:i:s', time() - $keepDays * 86400);

        return static::where('expires_at', '<', $limit)->delete()
            + static::where('revoked_at', '<', $limit)->delete();
    }

    // END 
    // ============================================

    public static function hashToken(string $plainToken): string
    {
        return hash('sha256', $plainToken);
    }

    public static function generateToken(): string
    {
        return bin2hex(random_bytes(self::TOKEN_BYTES));
    }

    // ============================================
    // RECHERCHE
    // ============================================

    public static function findByToken(string $plainToken): ?static
    {
        /** @var static|null $model */
        $model = static::where('token_hash', '=', self::hashToken($plainToken))->first();

        return $model;
    }

    /**
     * Session utilisable : existante, non révoquée, non expirée.
     */
    public static function findValid(string $plainToken): ?static
    {
        $session = static::findByToken($plainToken);

        return $session !== null && $session->isValid() ? $session : null;
    }

    public function user(): ?AuthenticatableInterface
    {
        $userId = $this->getAttribute('user_id');

        return $userId === null ? null : User::find($userId);
    }

    /**
     * Sessions actives d'un utilisateur, de la plus récemment utilisée
     * à la plus ancienne. Sert à afficher « vos appareils connectés ».
     *
     * @return list<static>
     */
    public static function activeFor(int $userId): array
    {
        /** @var list<static> $sessions */
        $sessions = static::queryActiveFor($userId)
            ->orderByDesc('last_activity_at')
            ->get();

        return $sessions;
    }

    public static function countActiveFor(int $userId): int
    {
        return static::queryActiveFor($userId)->count();
    }

    private static function queryActiveFor(int $userId): QueryBuilder
    {
        return static::where('user_id', '=', $userId)
            ->whereNull('revoked_at')
            ->where('expires_at', '>', date('Y-m-d H:i:s'));
    }

    // ============================================
    // ÉTAT
    // ============================================

    public function isRevoked(): bool
    {
        return !empty($this->revoked_at);
    }

    public function isExpired(): bool
    {
        $expiresAt = $this->getAttribute('expires_at');

        return $expiresAt === null || strtotime((string) $expiresAt) <= time();
    }

    public function isValid(): bool
    {
        return !$this->isRevoked() && !$this->isExpired();
    }

    public function remainingSeconds(): int
    {
        $expiresAt = $this->getAttribute('expires_at');

        if ($expiresAt === null) {
            return 0;
        }

        return max(0, strtotime((string) $expiresAt) - time());
    }

    /**
     * Secondes écoulées depuis la dernière activité — utile pour appliquer
     * un timeout d'inactivité plus court que la durée de vie absolue.
     */
    public function idleSeconds(): int
    {
        $lastActivity = $this->getAttribute('last_activity_at');

        if ($lastActivity === null) {
            return 0;
        }

        return max(0, time() - strtotime((string) $lastActivity));
    }

    public function isIdleFor(int $minutes): bool
    {
        return $this->idleSeconds() >= $minutes * 60;
    }

    /**
     * Compare l'empreinte de la requête courante à celle enregistrée.
     * Un changement d'IP ou d'user-agent n'invalide pas la session par
     * lui-même (IP mobile, mise à jour navigateur), mais peut justifier
     * une ré-authentification pour les actions sensibles.
     */
    public function matchesFingerprint(?string $ip, ?string $userAgent): bool
    {
        return $this->getAttribute('ip_address') === $ip
            && $this->getAttribute('user_agent') === $userAgent;
    }

    // ============================================
    //RÉVOCATION
    // ============================================

    /**
     * Prolonge la session à partir de maintenant (rotation de durée de vie).
     */
    public function extend(int $ttlMinutes = self::DEFAULT_TTL_MINUTES): bool
    {
        if (!$this->exists() || !$this->isValid()) {
            return false;
        }

        $now = time();

        return $this->update([
            'last_activity_at' => date('Y-m-d H:i:s', $now),
            'expires_at' => date('Y-m-d H:i:s', $now + $ttlMinutes * 60),
        ]);
    }
    public static function isUserOnline(int $userId): bool
    {
        return static::countActiveFor($userId) > 0;
    }
    /**
     * IDs des utilisateurs ayant au moins une session active.
     *
     * @return list<int>
     */
    public static function onlineUserIds(int $minutes = 5): array
    {
        $rows = User::table()
            ->where('last_seen_at', '>', date('Y-m-d H:i:s', time() - $minutes * 60))
            ->selectOnly('id')->get();

        return array_map(static fn($r) => (int) $r->id, $rows);
    }

    /**
     * Modèles User des utilisateurs connectés, triés par dernière activité.
     *
     * @return list<User>
     */
    public static function onlineUsers(): array
    {
        $ids = self::onlineUserIds();

        return $ids === [] ? [] : User::table()->whereIn('id', $ids)->get();
    }
}