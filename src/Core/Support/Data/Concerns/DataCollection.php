<?php

declare(strict_types=1);

namespace Core\Support\Data\Concerns;

/**
 * @property array $data
 * @property string $delimiter
 */
trait DataCollection
{
    public function only(array $keys): static
    {
        $result = [];
        foreach ($keys as $key) {
            if ($this->has($key)) {
                $result[$key] = $this->get($key);
            }
        }

        return new static($result, $this->delimiter);
    }

    public function except(array $keys): static
    {
        $result = $this->data;
        foreach ($keys as $key) {
            unset($result[$key]);
        }

        return new static($result, $this->delimiter);
    }

    public function map(callable $callback): static
    {
        return new static(array_map($callback, $this->data, array_keys($this->data)), $this->delimiter);
    }

    public function filter(?callable $callback = null): static
    {
        $result = $callback
            ? array_filter($this->data, $callback, ARRAY_FILTER_USE_BOTH)
            : array_filter($this->data);

        return new static($result, $this->delimiter);
    }

    public function reduce(callable $callback, mixed $initial = null): mixed
    {
        return array_reduce($this->data, $callback, $initial);
    }

    public function where(string $key, mixed $operator, mixed $value = null): static
    {
        if (func_num_args() === 2) {
            $value = $operator;
            $operator = '=';
        }

        return $this->filter(function ($item) use ($key, $operator, $value) {
            $itemValue = is_array($item) ? ($item[$key] ?? null) : null;

            return match ($operator) {
                '=' => $itemValue == $value,
                '!=' => $itemValue != $value,
                '>' => $itemValue > $value,
                '<' => $itemValue < $value,
                '>=' => $itemValue >= $value,
                '<=' => $itemValue <= $value,
                default => false,
            };
        });
    }

    public function sort(?callable $callback = null): static
    {
        $data = $this->data;
        $callback ? uasort($data, $callback) : asort($data);

        return new static($data, $this->delimiter);
    }

    public function first(?callable $callback = null, mixed $default = null): mixed
    {
        if ($callback === null) {
            return empty($this->data) ? $default : reset($this->data);
        }
        foreach ($this->data as $key => $value) {
            if ($callback($value, $key)) {
                return $value;
            }
        }

        return $default;
    }

    public function take(int $count): static
    {
        return new static(array_slice($this->data, 0, $count, true), $this->delimiter);
    }

    public function chunk(int $size): static
    {
        return new static(array_chunk($this->data, $size, true), $this->delimiter);
    }

    public function search(mixed $value, bool $strict = false): array
    {
        return $this->searchRecursive($this->data, $value, $strict);
    }

    public function unique(?string $key = null): static
    {
        if ($key === null) {
            return new static(array_unique($this->data, SORT_REGULAR), $this->delimiter);
        }

        $seen = [];
        $unique = [];
        foreach ($this->data as $item) {
            $value = is_array($item) ? ($item[$key] ?? null) : null;
            if (!in_array($value, $seen, true)) {
                $seen[] = $value;
                $unique[] = $item;
            }
        }

        return new static($unique, $this->delimiter);
    }

    public function groupBy(string $key): static
    {
        $result = [];
        foreach ($this->data as $item) {
            $groupKey = is_array($item) ? ($item[$key] ?? 'undefined') : 'undefined';
            $result[$groupKey][] = $item;
        }

        return new static($result, $this->delimiter);
    }

    public function pluck(string $valueKey, ?string $keyKey = null): array
    {
        if ($keyKey === null) {
            return array_column($this->data, $valueKey);
        }

        return array_column($this->data, $valueKey, $keyKey);
    }

    private function searchRecursive(array $data, mixed $needle, bool $strict, string $prefix = ''): array
    {
        $results = [];
        foreach ($data as $key => $value) {
            $currentKey = $prefix ? $prefix . $this->delimiter . $key : (string) $key;
            if (is_array($value)) {
                $results = array_merge($results, $this->searchRecursive($value, $needle, $strict, $currentKey));
            } elseif (($strict && $value === $needle) || (!$strict && $value == $needle)) {
                $results[] = $currentKey;
            }
        }

        return $results;
    }
}
