<?php

declare(strict_types=1);

namespace App\Database\Events;

use Core\Database\EventManager;
use App\Database\Procedures\CleanupActivityLogs;
use App\Database\Procedures\CleanupExpiredPasswordResets;
use App\Database\Procedures\CleanupExpiredVerifications;
use App\Database\Procedures\CleanupFailedLoginLogs;

final class RunDatabaseCleanup
{
    public const NAME = 'run_database_cleanup';

    public static function install(EventManager $events): void
    {
        $events->dropIfExists(self::NAME);
        $events->create(
            self::NAME,
            'EVERY 1 DAY',
            'BEGIN
                CALL ' . CleanupFailedLoginLogs::NAME . '();
                CALL ' . CleanupActivityLogs::NAME . '();
                CALL ' . CleanupExpiredVerifications::NAME . '();
                CALL ' . CleanupExpiredPasswordResets::NAME . '();
            END'
        );
    }
}
