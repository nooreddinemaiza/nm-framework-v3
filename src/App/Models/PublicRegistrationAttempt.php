<?php

declare(strict_types=1);

namespace App\Models;

use Core\Database\Model;

final class PublicRegistrationAttempt extends Model
{
    protected static string $table = 'public_registration_attempts';

    public static function countSuccessfulByIp(string $ip, int $minutes = 60): int
    {
        return static::where('ip_address', '=', $ip)
            ->where('successful', '=', 1)
            ->where('attempted_at', '>=', date('Y-m-d H:i:s', time() - $minutes * 60))
            ->count();
    }

    public static function countRecentByIp(string $ip, int $minutes = 60): int
    {
        return static::where('ip_address', '=', $ip)
            ->where('attempted_at', '>=', date('Y-m-d H:i:s', time() - $minutes * 60))
            ->count();
    }

    public static function record(
        string $ip,
        string $email,
        bool $successful,
        ?string $failureReason = null,
        ?int $userId = null,
    ): static {
        return static::create([
            'user_id' => $userId,
            'ip_address' => $ip,
            'email' => mb_strtolower(trim($email)),
            'successful' => (int) $successful,
            'failure_reason' => $failureReason,
            'attempted_at' => date('Y-m-d H:i:s'),
        ]);
    }
}
