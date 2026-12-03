<?php

declare(strict_types=1);

namespace Core\Logging;

use Stringable;

final class NullLogger extends AbstractLogger
{
    public function log(LogLevel|string $level, string|Stringable $message, array $context = []): void
    {
        // Volontairement vide.
    }
}