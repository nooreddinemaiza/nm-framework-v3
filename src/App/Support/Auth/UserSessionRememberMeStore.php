<?php

declare(strict_types=1);

namespace App\Support\Auth;

use App\Models\User;
use App\Models\UserSession;
use Core\Http\Session\RememberMeStoreInterface;

/**
 * Branche le modèle App\Models\UserSession (multi-appareils, révocable,
 * avec expiration) sur le contrat RememberMeStoreInterface attendu par
 * Core\Http\Session\Session.
 *
 * Câblage typique (bootstrap / conteneur DI) :
 *
 *   $session->setRememberMeStore(new UserSessionRememberMeStore());
 */
final class UserSessionRememberMeStore implements RememberMeStoreInterface
{
    /**
     * Tolérance (secondes) : deux requêtes parallèles qui présentent le même
     * cookie juste après une rotation ne doivent pas être prises pour un vol.
     */
    private const ROTATION_GRACE_SECONDS = 10;

    /**
     * @param int $sessionOnlyTtlMinutes Durée de vie de l'enregistrement DB
     *   pour une connexion SANS "remember me" (issue($remember=false)).
     *   Filet de sécurité côté base — la session PHP elle-même reste bornée
     *   par sa propre config (lifetime/idle_timeout).
     */
    public function __construct(private readonly int $sessionOnlyTtlMinutes = 1440)
    {
    }

    public function issue(int|string $userId, ?string $ip, ?string $userAgent, bool $remember = true): string
    {
        $ttlMinutes = $remember ? UserSession::DEFAULT_TTL_MINUTES : $this->sessionOnlyTtlMinutes;

        // start() analyse le user-agent (DeviceParser) et renseigne public_id,
        // device_*, is_remembered.
        [$plainToken] = UserSession::start((int) $userId, $ip, $userAgent, $ttlMinutes, $remember);

        return $plainToken;
    }

    /**
     * Appelée une fois par requête (cache dans Session::validateSessionRecord()).
     * 2 requêtes SQL : session par index unique token_hash, utilisateur par clé primaire.
     */
    public function validate(string $plainToken, ?string $ip = null): int|string|null
    {
        $session = UserSession::findValid($plainToken);

        if ($session === null) {
            return null;
        }

        $user = $session->user();

        if (!$user instanceof User || !$user->is_active() || !$session->isValidFor($user)) {
            return null;
        }

        $session->touch($ip); // au plus une écriture par minute

        return $session->getAttribute('user_id');
    }

    public function rotate(string $oldPlainToken): ?string
    {
        // Atomique : un seul appelant « gagne » la révocation de l'ancienne ligne.
        return UserSession::rotate($oldPlainToken);
    }

    public function revoke(string $plainToken, string $reason = UserSession::REASON_LOGOUT): void
    {
        UserSession::findByToken($plainToken)?->revoke($reason);
    }

    public function revokeAllForUser(
        int|string $userId,
        mixed $exceptToken = null,
        string $reason = UserSession::REASON_USER_REVOKED,
    ): void {
        $exceptId = null;

        if ($exceptToken !== null) {
            $exceptKey = UserSession::findByToken((string) $exceptToken)?->getKey();
            // Cast obligatoire : revokeAllFor() attend un ?int (strict_types)
            // alors que le pilote SQL peut renvoyer l'id sous forme de chaîne.
            $exceptId = $exceptKey === null ? null : (int) $exceptKey;
        }

        UserSession::revokeAllFor((int) $userId, $exceptId, $reason);
    }

    public function revokeIfReplayed(string $plainToken): bool
    {
        $old = UserSession::findByToken($plainToken);

        if ($old === null || $old->getAttribute('revoked_reason') !== UserSession::REASON_ROTATED) {
            return false;
        }

        $rotatedAt = strtotime((string) $old->getAttribute('revoked_at'));
        if ($rotatedAt !== false && time() - $rotatedAt <= self::ROTATION_GRACE_SECONDS) {
            return false; // course entre deux requêtes parallèles : on refuse, sans punir
        }

        // Propriétaire lu en BASE, jamais dans le cookie.
        $userId = (int) $old->getAttribute('user_id');
        $user = User::find($userId);

        if ($user instanceof User) {
            $user->forceLogout(UserSession::REASON_SECURITY);
        } else {
            UserSession::revokeAllFor($userId, null, UserSession::REASON_SECURITY);
        }

        return true;
    }

    public function listForUser(int|string $userId, ?string $currentToken = null): array
    {
        // Comparaison par hash : aucune requête supplémentaire pour repérer la session courante.
        $currentHash = $currentToken !== null ? UserSession::hashToken($currentToken) : null;

        $rows = [];
        foreach (UserSession::activeFor((int) $userId) as $session) {
            $rows[] = [
                'id' => (string) $session->getAttribute('public_id'),
                'ip_address' => $session->getAttribute('ip_address'),
                'last_ip_address' => $session->getAttribute('last_ip_address'),
                'user_agent' => $session->getAttribute('user_agent'),
                'device_name' => $session->getAttribute('device_name'),
                'device_type' => $session->getAttribute('device_type'),
                'browser' => $session->getAttribute('browser'),
                'platform' => $session->getAttribute('platform'),
                'is_remembered' => (bool) $session->getAttribute('is_remembered'),
                'created_at' => $session->getAttribute('created_at'),
                'last_activity_at' => $session->getAttribute('last_activity_at'),
                'expires_at' => $session->getAttribute('expires_at'),
                'current' => $currentHash !== null
                    && hash_equals($currentHash, (string) $session->getAttribute('token_hash')),
            ];
        }

        return $rows;
    }
}