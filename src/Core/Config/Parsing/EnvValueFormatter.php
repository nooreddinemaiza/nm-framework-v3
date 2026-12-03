<?php

declare(strict_types=1);

namespace Core\Config\Parsing;

use Core\Config\Contracts\EnvValueFormatterInterface;

final class EnvValueFormatter implements EnvValueFormatterInterface
{
    public function formatLine(string $key, mixed $value): string
    {
        if (is_bool($value)) {
            $value = $value ? 'true' : 'false';
        }

        $value = (string) $value;

        if ($this->needsQuotes($value)) {
            $value = '"' . addcslashes($value, '"\\') . '"';
        }

        return "{$key}={$value}\n";
    }

    private function needsQuotes(string $value): bool
    {
        return preg_match('/[\s#\'"\\\\]/', $value) === 1;
    }
}
