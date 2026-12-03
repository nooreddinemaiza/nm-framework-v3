<?php

declare(strict_types=1);

namespace Core\Logging;

use Stringable;

interface LoggerInterface
{
    /** @param array<string, mixed> $context */
    public function emergency(string|Stringable $message, array $context = []): void;

    /** @param array<string, mixed> $context */
    public function alert(string|Stringable $message, array $context = []): void;

    /** @param array<string, mixed> $context */
    public function critical(string|Stringable $message, array $context = []): void;

    /** @param array<string, mixed> $context */
    public function error(string|Stringable $message, array $context = []): void;

    /** @param array<string, mixed> $context */
    public function warning(string|Stringable $message, array $context = []): void;

    /** @param array<string, mixed> $context */
    public function notice(string|Stringable $message, array $context = []): void;

    /** @param array<string, mixed> $context */
    public function info(string|Stringable $message, array $context = []): void;

    /** @param array<string, mixed> $context */
    public function debug(string|Stringable $message, array $context = []): void;

    /**
     * @param array<string, mixed> $context Peut contenir des placeholders interpolés
     *        dans le message via la syntaxe {clé}, plus des données additionnelles.
     */
    public function log(LogLevel|string $level, string|Stringable $message, array $context = []): void;
}