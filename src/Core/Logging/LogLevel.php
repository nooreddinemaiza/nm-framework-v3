<?php

declare(strict_types=1);

namespace Core\Logging;

enum LogLevel: string
{
    case Emergency = 'emergency';
    case Alert     = 'alert';
    case Critical  = 'critical';
    case Error     = 'error';
    case Warning   = 'warning';
    case Notice    = 'notice';
    case Info      = 'info';
    case Debug     = 'debug';

    /**
     * Convention syslog : 0 = le plus sévère, 7 = le moins sévère.
     * Utilisé pour filtrer selon un niveau minimum (ex: ignorer debug/info en prod).
     */
    public function priority(): int
    {
        return match ($this) {
            self::Emergency => 0,
            self::Alert     => 1,
            self::Critical  => 2,
            self::Error     => 3,
            self::Warning   => 4,
            self::Notice    => 5,
            self::Info      => 6,
            self::Debug     => 7,
        };
    }
}