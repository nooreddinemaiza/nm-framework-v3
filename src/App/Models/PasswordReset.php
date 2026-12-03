<?php

declare(strict_types=1);

namespace App\Models;

use Core\Database\Model;
use Core\Database\QueryBuilder;
use Core\Security\Hasher;
use DateTimeImmutable;

/**
 * Jeton de réinitialisation de mot de passe.
 *
 * Le jeton n'est JAMAIS stocké en clair : seul son hash SHA-256 est persisté
 * dans la colonne `token`. Le jeton en clair n'existe qu'une fois, au moment
 * de issue(), pour être envoyé par email.
 *
 * @property int         $id
 * @property int         $user_id
 * @property string      $token         Hash du jeton (jamais la valeur en clair)
 * @property string      $expires_at
 * @property string|null $used_at
 * @property string|null $requested_ip
 * @property string      $created_at
 * @property string      $updated_at
 */
final class PasswordReset extends Model
{
    protected static string $table = 'password_resets';

    protected static string $primaryKey = 'id';

    protected static bool $timestamps = true;

    protected static bool $softDeletes = false;

    /**
     * Le hash du jeton ne doit jamais apparaître dans une réponse API,
     * un log ou un var_dump.
     *
     * @var list<string>
     */
    protected static array $hidden = ['token'];

    /** Durée de validité par défaut d'un jeton, en minutes. */
    public const DEFAULT_TTL_MINUTES = 60;

    /**
     * Crée un nouveau jeton pour l'utilisateur et retourne le jeton en clair
     * (seule valeur exploitable pour construire le code/lien envoyé par
     * email — il n'est récupérable nulle part ailleurs ensuite).
     * Retourne une chaîne vide si la création a échoué.
     */
    public static function issue(
        int $userId,
        ?string $ip = null,
        int $ttlMinutes = self::DEFAULT_TTL_MINUTES
    ): string {
        $token = Hasher::hashedToken();

        $expiresAt = (new DateTimeImmutable())
            ->modify("+{$ttlMinutes} minutes")
            ->format('Y-m-d H:i:s');

        $reset = static::create([
            'user_id' => $userId,
            'token' => $token['hash'],
            'expires_at' => $expiresAt,
            'used_at' => null,
            'requested_ip' => $ip,
        ]);

        return $reset instanceof self ? $token['plain'] : '';
    }

    /**
     * Toutes les demandes d'un utilisateur, de la plus récente à la plus ancienne.
     */
    public static function forUser(int $userId): QueryBuilder
    {
        return static::where('user_id', '=', $userId)->latest();
    }

    public static function getLastOne(mixed $userId): ?static
    {
        $reset = static::where('user_id', '=', $userId)
            ->orderBy(static::$primaryKey, 'DESC')
            ->first();

        return $reset instanceof self ? $reset : null;
    }

    /**
     * Vérifie un code en clair contre le dernier jeton actif de l'utilisateur.
     * Retourne l'enregistrement correspondant (à marquer comme utilisé par
     * l'appelant) si le code est valide, sinon null.
     */
    public static function verifyCode(int $userId, string $code): ?static
    {
        $reset = static::getLastOne($userId);

        if ($reset === null || !$reset->isActive()) {
            return null;
        }

        $hasher = new Hasher();
        if (!$hasher->verify($code, $reset->token)) {
            return null;
        }

        return $reset;
    }

    // ============================================
    // ÉTAT DU JETON
    // ============================================

    public function isUsed(): bool
    {
        return !empty($this->used_at);
    }

    public function isExpired(): bool
    {
        if (empty($this->expires_at)) {
            return true;
        }

        return new DateTimeImmutable((string) $this->expires_at) <= new DateTimeImmutable();
    }

    public function isActive(): bool
    {
        return !$this->isExpired() && !$this->isUsed();
    }

    public function isValid(): bool
    {
        return $this->isActive();
    }

    /**
     * Secondes restantes avant expiration (0 si déjà expiré).
     */
    public function remainingSeconds(): int
    {
        if (empty($this->expires_at)) {
            return 0;
        }

        $diff = (new DateTimeImmutable((string) $this->expires_at))->getTimestamp()
            - (new DateTimeImmutable())->getTimestamp();

        return max(0, $diff);
    }

    // ============================================
    // CONSOMMATION / NETTOYAGE
    // ============================================

    /**
     * Marque le jeton comme consommé. Retourne false s'il l'était déjà ou
     * s'il n'est plus valide — un jeton ne peut servir qu'une fois.
     */
    public function markAsUsed(): bool
    {
        if (!$this->exists() || !$this->isValid()) {
            return false;
        }

        return $this->update([
            'used_at' => (new DateTimeImmutable())->format('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Invalide toutes les demandes encore ouvertes d'un utilisateur.
     * À appeler après un changement de mot de passe réussi, ou avant d'émettre
     * un nouveau jeton si l'on veut n'en garder qu'un seul actif.
     *
     * @return int Nombre de lignes affectées
     */
    public static function invalidateAllFor(int $userId): int
    {
        return static::where('user_id', '=', $userId)
            ->whereNull('used_at')
            ->update([
                'used_at' => (new DateTimeImmutable())->format('Y-m-d H:i:s'),
            ]);
    }

    /**
     * Supprime les jetons expirés (tâche planifiée de maintenance).
     *
     * @return int Nombre de lignes supprimées
     */
    public static function purgeExpired(): int
    {
        return static::where(
            'expires_at',
            '<',
            (new DateTimeImmutable())->format('Y-m-d H:i:s')
        )->delete();
    }

    // ============================================
    // ANTI-ABUS
    // ============================================

    /**
     * Nombre de demandes émises par un utilisateur depuis X minutes.
     * Utile pour limiter le spam de « mot de passe oublié ».
     */
    public static function recentCountFor(int $userId, int $minutes = 15): int
    {
        $since = (new DateTimeImmutable())
            ->modify("-{$minutes} minutes")
            ->format('Y-m-d H:i:s');

        return static::where('user_id', '=', $userId)
            ->where('created_at', '>=', $since)
            ->count();
    }

    public static function isThrottled(int $userId, int $maxAttempts = 3, int $minutes = 15): bool
    {
        return static::recentCountFor($userId, $minutes) >= $maxAttempts;
    }
}