<?php

declare(strict_types=1);

namespace App\Database\Procedures;

use Core\Database\ProcedureManager;

final class CleanupExpiredVerifications
{
    public const NAME = 'cleanup_expired_verifications';

    public static function install(ProcedureManager $procedures): void
    {
        $procedures->dropIfExists(self::NAME);
        $procedures->create(
            self::NAME,
            '',
            'BEGIN
                DELETE FROM verifications
                WHERE (used_at IS NOT NULL OR expires_at < CURRENT_TIMESTAMP)
                  AND updated_at < CURRENT_TIMESTAMP - INTERVAL 7 DAY;
            END'
        );
    }
}
