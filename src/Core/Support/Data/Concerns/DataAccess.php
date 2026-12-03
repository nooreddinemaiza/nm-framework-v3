<?php

declare(strict_types=1);

namespace Core\Support\Data\Concerns;

use InvalidArgumentException;

/**
 * @property array $data
 * @property string $delimiter
 */
trait DataAccess
{
    public function get(string $key, mixed $default = null): mixed
    {
        if ($key === '') {
            return $default;
        }

        $value = $this->data;
        foreach (explode($this->delimiter, $key) as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }

        return $value;
    }

    public function set(string $key, mixed $value): static
    {
        if ($key === '') {
            throw new InvalidArgumentException('La clé ne peut pas être vide');
        }

        $segments = explode($this->delimiter, $key);
        $ref = &$this->data;

        foreach ($segments as $segment) {
            if (!isset($ref[$segment]) || !is_array($ref[$segment])) {
                $ref[$segment] = [];
            }
            $ref = &$ref[$segment];
        }

        $ref = $value;

        return $this;
    }

    public function has(string $key): bool
    {
        static $missing;
        $missing ??= new \stdClass();

        return $this->get($key, $missing) !== $missing;
    }

    /**
     * Vrai uniquement si TOUTES les clés existent (niveau racine ou en dot-notation).
     */
    public function hasAll(array $keys): bool
    {
        foreach ($keys as $key) {
            if (!$this->has($key)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Vrai si AU MOINS UNE des clés existe.
     */
    public function hasAny(array $keys): bool
    {
        foreach ($keys as $key) {
            if ($this->has($key)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Vrai si les clés racines présentes sont EXACTEMENT (et seulement) celles données,
     * ni plus, ni moins. Comparaison sur les clés de premier niveau (comme except()/only()).
     */
    public function hasOnly(array $keys): bool
    {
        $current = $this->normalizeKeys(array_keys($this->data));
        $expected = $this->normalizeKeys($keys);

        return $current === $expected;
    }

    private function normalizeKeys(array $keys): array
    {
        $keys = array_values(array_unique(array_map('strval', $keys)));
        sort($keys);

        return $keys;
    }

    public function remove(string $key): static
    {
        if ($key === '') {
            return $this;
        }

        $segments = explode($this->delimiter, $key);
        $ref = &$this->data;

        while (count($segments) > 1) {
            $segment = array_shift($segments);
            if (!isset($ref[$segment]) || !is_array($ref[$segment])) {
                return $this;
            }
            $ref = &$ref[$segment];
        }

        unset($ref[array_shift($segments)]);

        return $this;
    }

    public function forget(string|array $keys): static
    {
        foreach ((array) $keys as $key) {
            $this->remove($key);
        }

        return $this;
    }
}
