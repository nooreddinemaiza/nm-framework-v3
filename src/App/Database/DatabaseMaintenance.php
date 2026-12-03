<?php

declare(strict_types=1);

namespace App\Database;

use App\Database\Events\RunDatabaseCleanup;
use App\Database\Procedures\CleanupActivityLogs;
use App\Database\Procedures\CleanupExpiredPasswordResets;
use App\Database\Procedures\CleanupExpiredVerifications;
use App\Database\Procedures\CleanupFailedLoginLogs;
use Core\Database\EventManager;
use Core\Database\ProcedureManager;

final class DatabaseMaintenance
{
    /**
     * Installs all application routines and scheduled events.
     *
     * Re-running this method replaces definitions, making deployments
     * deterministic when procedure bodies evolve.
     *
     * @return list<string>
     */
    public static function install(
        ProcedureManager $procedures,
        EventManager $events,
    ): array {
        CleanupFailedLoginLogs::install($procedures);
        CleanupActivityLogs::install($procedures);
        CleanupExpiredVerifications::install($procedures);
        CleanupExpiredPasswordResets::install($procedures);
        RunDatabaseCleanup::install($events);

        return [
            CleanupFailedLoginLogs::NAME,
            CleanupActivityLogs::NAME,
            CleanupExpiredVerifications::NAME,
            CleanupExpiredPasswordResets::NAME,
            RunDatabaseCleanup::NAME,
        ];
    }

    /**
     * Runs the cleanup immediately for installations where the MySQL event
     * scheduler is disabled or for an explicit cron/CLI maintenance command.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public static function runCleanup(ProcedureManager $procedures): array
    {
        return [
            CleanupFailedLoginLogs::NAME => $procedures->call(CleanupFailedLoginLogs::NAME),
            CleanupActivityLogs::NAME => $procedures->call(CleanupActivityLogs::NAME),
            CleanupExpiredVerifications::NAME => $procedures->call(CleanupExpiredVerifications::NAME),
            CleanupExpiredPasswordResets::NAME => $procedures->call(CleanupExpiredPasswordResets::NAME),
        ];
    }
}
