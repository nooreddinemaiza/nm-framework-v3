<?php

declare(strict_types=1);

namespace App\Database\Procedures;

use Core\Database\ProcedureManager;

final class CleanupActivityLogs
{
    public const NAME = 'cleanup_activity_logs';

    public static function install(ProcedureManager $procedures): void
    {
        $procedures->dropIfExists(self::NAME);
        $procedures->create(
            self::NAME,
            '',
            'BEGIN
                DELETE FROM activity_logs
                WHERE created_at < CURRENT_TIMESTAMP - INTERVAL 30 DAY;
            END'
        );
    }
}
