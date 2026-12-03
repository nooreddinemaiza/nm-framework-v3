<?php

declare(strict_types=1);

namespace Core\Http;

use ArrayIterator;
use Countable;
use IteratorAggregate;
use Traversable;

/**
 * Conteneur simple clé/valeur, utilisé pour GET, POST, cookies, attributs de route.
 *
 * Volontairement sans dot-notation ici (contrairement à Core\Config\Config) : les
 * données HTTP brutes sont un tableau à plat par nature. Le dot-notation reviendra
 * naturellement si un jour on veut lire des tableaux imbriqués façon `user[name]`.
 *
 * @implements IteratorAggregate<string, mixed>
 */
class ParameterBag implements Countable, IteratorAggregate
{
    public function __construct(protected array $parameters = [])
    {
    }

    public function all(): array
    {
        return $this->parameters;
    }

    /**
     * @return list<string>
     */
    public function keys(): array
    {
        return array_keys($this->parameters);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->parameters[$key] ?? $default;
    }

    /**
     * Lecture typée : une donnée HTTP peut être un tableau (?a[]=1) là où l'on attend une chaîne.
     * Ces accesseurs renvoient le défaut au lieu de provoquer un TypeError (500) sous strict_types.
     */
    public function getString(string $key, string $default = ''): string
    {
        $value = $this->parameters[$key] ?? null;

        return is_scalar($value) || $value instanceof \Stringable ? (string) $value : $default;
    }

    public function getInt(string $key, int $default = 0): int
    {
        $value = $this->parameters[$key] ?? null;

        if (is_int($value)) {
            return $value;
        }

        return is_string($value) && preg_match('/^-?\d{1,18}$/D', $value) === 1 ? (int) $value : $default;
    }

    public function getBool(string $key, bool $default = false): bool
    {
        $value = $this->parameters[$key] ?? null;

        if (!is_scalar($value)) {
            return $default;
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $default;
    }

    /**
     * @return array<int|string, mixed>
     */
    public function getArray(string $key): array
    {
        $value = $this->parameters[$key] ?? null;

        return is_array($value) ? $value : [];
    }

    public function set(string $key, mixed $value): void
    {
        $this->parameters[$key] = $value;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->parameters);
    }

    public function remove(string $key): void
    {
        unset($this->parameters[$key]);
    }

    public function count(): int
    {
        return count($this->parameters);
    }

    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->parameters);
    }
}