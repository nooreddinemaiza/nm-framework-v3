<?php

declare(strict_types=1);

namespace Core\Support\Data\Concerns;

/**
 * @property array $data
 * @property string $delimiter
 */
trait DataTransformation
{
    public function clone(): static
    {
        return new static($this->data, $this->delimiter);
    }

    public function flatten(string $separator = '.'): static
    {
        return new static($this->flattenArray($this->data, '', $separator), $this->delimiter);
    }

    public function keysToSnakeCase(): static
    {
        return new static($this->transformKeys($this->data, 'snake'), $this->delimiter);
    }

    public function keysToCamelCase(): static
    {
        return new static($this->transformKeys($this->data, 'camel'), $this->delimiter);
    }

    public function toLower(): static
    {
        return $this->map(fn ($v) => is_string($v) ? mb_strtolower($v) : $v);
    }

    public function toUpper(): static
    {
        return $this->map(fn ($v) => is_string($v) ? mb_strtoupper($v) : $v);
    }

    public function sanitize(array $options = []): static
    {
        $opts = array_merge([
            'strip_tags' => true,
            'trim' => true,
            'htmlspecialchars' => true,
        ], $options);

        $sanitized = [];

        foreach ($this->data as $key => $value) {
            if (!is_string($value)) {
                $sanitized[$key] = $value;
                continue;
            }

            $sanitizedValue = $value;

            if ($opts['trim']) {
                $sanitizedValue = trim($sanitizedValue);
            }
            if ($opts['strip_tags']) {
                $sanitizedValue = strip_tags($sanitizedValue);
            }
            if ($opts['htmlspecialchars']) {
                $sanitizedValue = htmlspecialchars($sanitizedValue, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }

            $sanitized[$key] = $sanitizedValue;
        }

        return new static($sanitized, $this->delimiter);
    }

    private function flattenArray(array $data, string $prefix = '', string $separator = '.'): array
    {
        $result = [];
        foreach ($data as $key => $value) {
            $newKey = $prefix ? $prefix . $separator . $key : (string) $key;
            if (is_array($value) && !empty($value)) {
                $result = array_merge($result, $this->flattenArray($value, $newKey, $separator));
            } else {
                $result[$newKey] = $value;
            }
        }

        return $result;
    }

    private function transformKeys(array $data, string $type): array
    {
        $result = [];
        foreach ($data as $key => $value) {
            $newKey = $type === 'snake' ? $this->toSnakeCase((string) $key) : $this->toCamelCase((string) $key);
            $result[$newKey] = is_array($value) ? $this->transformKeys($value, $type) : $value;
        }

        return $result;
    }

    private function toSnakeCase(string $string): string
    {
        return strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', $string));
    }

    private function toCamelCase(string $string): string
    {
        return lcfirst(str_replace('_', '', ucwords($string, '_')));
    }
}
