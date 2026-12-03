<?php

declare(strict_types=1);

namespace Core\Security\Auth;

use Core\Http\Session\UserSessionInterface;
use Core\Security\Authorization\RoleInterface;

interface AuthenticatableInterface
{
    public function getAuthIdentifier(): int|string;
    public function getAuthPassword(): string;
    public function verifyPassword(string $password): bool;
    public function updatePassword(string $password): bool;
    public function canChangePassword(): bool;
    public function getEmail(): string;
    public function getName(): string;
    public function isTwoFactorEnabled(): bool;
    public function isEmailVerified(): bool;
    public function toggleTwoFactor(): bool;
    public function isTwoFactorMethod(string $method): bool;
    public function getTwoFactorMethod(): ?string;
    public function isLocked(): bool;
    public function is_active();
    public function activate(bool $activate = true): bool;
    public function lockedRemainingSeconds(): int;
    public function incrementFailedAttempts(int $maxAttempts = 5, int $lockMinutes = 15): void;
    public function resetFailedAttempts(): void;
    public function recordSuccessfulLogin(string $ip): void;
    public function recoveryToken(): ?string;
    public function recoveryTtl(): int;
    public function sessions(): array;
    public function sessionsCount(): int;
    public function startSession(?string $ip = null, ?string $userAgent = null, int $ttlMinutes = UserSessionInterface::DEFAULT_TTL_MINUTES): array;
    public function revokeSessions(?UserSessionInterface $except = null, string $reason = UserSessionInterface::REASON_USER_REVOKED): int;
    public function logout(?UserSessionInterface $session = null): void;
    public function isResetThrottled(): bool;
    public function resetPasswordWith(string $newPassword): bool;
    public function roles(): array;
    public function hasRole(string $slug): bool;
    public function isSuper(): bool;
    public function hasPermission(string $permissionName): bool;
    public function assignRole(RoleInterface $role): bool;
    public function removeRole(RoleInterface $role): bool;
    public function highestRoleLevel(): int;
}
