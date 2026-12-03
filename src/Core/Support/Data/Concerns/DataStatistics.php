<?php

declare(strict_types=1);

namespace Core\Support\Data\Concerns;

/**
 * @property array $data
 */
trait DataStatistics
{
    public function sum(?string $key = null): int|float
    {
        $values = $key ? array_column($this->data, $key) : $this->data;

        return array_sum(array_filter($values, 'is_numeric'));
    }

    public function avg(?string $key = null): float
    {
        $values = array_filter($key ? array_column($this->data, $key) : $this->data, 'is_numeric');

        return $values ? array_sum($values) / count($values) : 0.0;
    }

    public function min(?string $key = null): mixed
    {
        $values = array_filter($key ? array_column($this->data, $key) : $this->data, 'is_numeric');

        return $values ? min($values) : null;
    }

    public function max(?string $key = null): mixed
    {
        $values = array_filter($key ? array_column($this->data, $key) : $this->data, 'is_numeric');

        return $values ? max($values) : null;
    }

    // ==================== ACCÈS TYPÉ ====================

    public function asString(string $key, string $default = ''): string
    {
        return (string) ($this->get($key) ?? $default);
    }

    public function asInt(string $key, int $default = 0): int
    {
        $value = $this->get($key, $default);

        return is_numeric($value) ? (int) $value : $default;
    }

    public function asFloat(string $key, float $default = 0.0): float
    {
        $value = $this->get($key, $default);

        return is_numeric($value) ? (float) $value : $default;
    }

    public function asBool(string $key, bool $default = false): bool
    {
        $value = $this->get($key, $default);

        return is_bool($value) ? $value : filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    public function asArray(string $key, array $default = []): array
    {
        $value = $this->get($key, $default);

        return is_array($value) ? $value : $default;
    }
}
