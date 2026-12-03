<?php

declare(strict_types=1);

namespace Core\Cache;

use Closure;
use InvalidArgumentException;

final class CacheManager implements CacheInterface
{
    /** @var array<string, CacheInterface> */
    private array $resolved = [];
    private bool $enabled = false;
    /** @var array<string, Closure(): CacheInterface> */
    private array $factories = [];

    public function __construct(private string $default)
    {
    }

    public function enabled(?bool $status = null): bool
    {
        if (!is_null($status)) {
            $this->enabled = $status;
        }

        return $this->enabled;
    }

    /**
     * @param Closure(): CacheInterface $factory
     */
    public function extend(string $name, Closure $factory): void
    {
        $this->factories[$name] = $factory;
        unset($this->resolved[$name]);
    }

    public function store(?string $name = null): CacheInterface
    {
        $name ??= $this->default;

        return $this->resolved[$name] ??= $this->createStore($name);
    }

    public function setDefault(string $name): void
    {
        $this->default = $name;
    }

    public function getDefault(): string
    {
        return $this->default;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->store()->get($key, $default);
    }

    public function set(string $key, mixed $value, ?int $ttlSeconds = null): bool
    {
        return $this->store()->set($key, $value, $ttlSeconds);
    }

    public function has(string $key): bool
    {
        return $this->store()->has($key);
    }

    public function delete(string $key): bool
    {
        return $this->store()->delete($key);
    }

    public function clear(): bool
    {
        return $this->store()->clear();
    }

    public function remember(string $key, ?int $ttlSeconds, Closure $callback): mixed
    {
        return $this->store()->remember($key, $ttlSeconds, $callback);
    }

    public function increment(string $key, int $by = 1): int
    {
        return $this->store()->increment($key, $by);
    }

    public function decrement(string $key, int $by = 1): int
    {
        return $this->store()->decrement($key, $by);
    }

    public function update(string $key, Closure $callback, ?int $ttlSeconds = null, bool $keepTtl = false): mixed
    {
        return $this->store()->update($key, $callback, $ttlSeconds, $keepTtl);
    }

    /**
     * Purge le store par défaut, ou le store nommé (utile pour un cron).
     */
    public function purgeExpired(?string $store = null): int
    {
        return $this->store($store)->purgeExpired();
    }

    private function createStore(string $name): CacheInterface
    {
        if (!isset($this->factories[$name])) {
            throw new InvalidArgumentException("Aucun store de cache nommé [{$name}] n'est enregistré.");
        }

        return ($this->factories[$name])();
    }
}