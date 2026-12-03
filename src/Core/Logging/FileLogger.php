<?php

declare(strict_types=1);

namespace Core\Logging;

use DateTimeImmutable;
use JsonException;
use RuntimeException;
use Stringable;

final class FileLogger extends AbstractLogger
{
    public function __construct(
        private readonly string $path,
        private readonly LogLevel|string $minLevel = LogLevel::Debug,
    ) {}

    public function log(LogLevel|string $level, string|Stringable $message, array $context = []): void
    {
        $level = $this->normalizeLevel($level);

        // Priorité numériquement plus GRANDE = moins sévère (convention syslog) :
        // on ignore tout ce qui est moins sévère que le seuil configuré.
        if ($level->priority() > $this->minLevel->priority()) {
            return;
        }

        $this->write($this->format($level, (string) $message, $context));
    }

    private function normalizeLevel(LogLevel|string $level): LogLevel
    {
        return $level instanceof LogLevel ? $level : LogLevel::from(strtolower($level));
    }

    private function format(LogLevel $level, string $message, array $context): string
    {
        $timestamp    = (new DateTimeImmutable())->format('Y-m-d H:i:s');
        $interpolated = MessageInterpolator::interpolate($message, $context);
        $extra        = $this->formatExtraContext($context);

        return "[{$timestamp}] {$level->value}: {$interpolated}{$extra}" . PHP_EOL;
    }

    /**
     * @param array<string, mixed> $context
     */
    private function formatExtraContext(array $context): string
    {
        if ($context === []) {
            return '';
        }

        try {
            $json = json_encode($context, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        } catch (JsonException) {
            return ' [contexte non sérialisable]';
        }

        return ' ' . $json;
    }

    private function write(string $line): void
    {
        $dir = dirname($this->path);

        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new RuntimeException("Impossible de créer le répertoire de logs [{$dir}].");
        }

        if (file_put_contents($this->path, $line, FILE_APPEND | LOCK_EX) === false) {
            throw new RuntimeException("Impossible d'écrire dans le fichier de logs [{$this->path}].");
        }
    }
}
