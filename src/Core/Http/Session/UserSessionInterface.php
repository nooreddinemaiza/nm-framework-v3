<?php

declare(strict_types=1);

namespace Core\Http\Session;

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
interface UserSessionInterface
{
    public const REASON_USER_REVOKED = 'user_revoked';
    public const DEFAULT_TTL_MINUTES = 43200;
    public const REASON_LOGOUT = 'logout';

    public static function hashToken(string $plainToken): string;
    public static function generateToken(): string;
    public static function start(int $userId, ?string $ip = null, ?string $userAgent = null, int $ttlMinutes = self::DEFAULT_TTL_MINUTES): array;
    public static function findByToken(string $plainToken): ?static;
    public static function findValid(string $plainToken): ?static;
    public static function activeFor(int $userId): array;
    public static function countActiveFor(int $userId): int;
    public static function revokeAllFor(int $userId, ?int $exceptSessionId = null): int;
    public static function purge(int $keepDays = 30): int;
    public function user(): ?AuthenticatableInterface;
    public function isRevoked(): bool;
    public function isExpired(): bool;
    public function isValid(): bool;
    public function remainingSeconds(): int;
    public function idleSeconds(): int;
    public function isIdleFor(int $minutes): bool;
    public function matchesFingerprint(?string $ip, ?string $userAgent): bool;
    public function touch(?string $ip = null, int $throttleSeconds = 60): bool;
    public function extend(int $ttlMinutes = self::DEFAULT_TTL_MINUTES): bool;
    public function revoke(string $reason = self::REASON_LOGOUT, ?int $by = null): bool;
}