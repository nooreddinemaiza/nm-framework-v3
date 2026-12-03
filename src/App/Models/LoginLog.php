<?php

declare(strict_types=1);

namespace App\Models;

use Core\Database\Model;

final class LoginLog extends Model
{
    protected static string $table = 'login_logs';
    public const FAIL_BAD_PASSWORD = 'bad_password';
    public const FAIL_UNKNOWN_USER = 'unknown_user';
    public const FAIL_LOCKED = 'account_locked';
    public const FAIL_INACTIVE = 'account_inactive';
    public const FAIL_BAD_2FA = 'bad_2fa';

    public static function record(
        ?int $userId,
        string $email,
        bool $successful,
        ?string $failureReason,
        string $ipAddress,
        ?string $userAgent,
        ?int $userSessionId = null,   // remplace $isActive
    ): static {
        return static::create([
            'user_id' => $userId,
            'user_session_id' => $userSessionId,
            'email' => $email,
            'successful' => (int) $successful,
            'failure_reason' => $failureReason,
            'ip_address' => $ipAddress,
            'user_agent' => $userAgent,
            'attempted_at' => date('Y-m-d H:i:s'),
        ]);
    }
    /**
     * Marque la session de connexion réussie comme terminée (déconnexion).
     */
    public static function closeActiveSession(int|string $userId): void
    {
        $log = static::where('user_id', '=', $userId)
            ->where('is_active', '=', true)
            ->first();

        if ($log === null) {
            return;
        }

        $log->setAttribute('is_active', 0);
        $log->setAttribute('logged_out_at', date('Y-m-d H:i:s'));
        $log->save();
    }
    public static function countRecentFailuresByIp(string $ip, int $minutes = 15): int
    {
        return static::where('ip_address', '=', $ip)
            ->where('successful', '=', false)
            ->where('attempted_at', '>=', date('Y-m-d H:i:s', time() - $minutes * 60))
            ->count();
    }
}
