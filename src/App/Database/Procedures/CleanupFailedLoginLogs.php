<?php

declare(strict_types=1);

namespace App\Database\Procedures;

use Core\Database\ProcedureManager;

final class CleanupFailedLoginLogs
{
    public const NAME = 'cleanup_failed_login_logs';

    public static function install(ProcedureManager $procedures): void
    {
        $procedures->dropIfExists(self::NAME);
        $procedures->create(
            self::NAME,
            '',
            'BEGIN
                DELETE FROM login_logs
                WHERE successful = 0
                  AND is_active = 0
                  AND attempted_at < CURRENT_TIMESTAMP - INTERVAL 90 DAY;
            END'
        );
    }
}
