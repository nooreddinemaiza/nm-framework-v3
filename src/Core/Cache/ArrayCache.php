<?php

declare(strict_types=1);

namespace Core\Cache;

use Closure;

/**
 * Cache en mémoire (durée de vie = la requête / le processus).
 * Utile pour les tests et pour les workers longue durée.
 *
 * Pas de verrou nécessaire : PHP est mono-thread par processus, donc
 * update()/increment() sont atomiques par construction.
 */
final class ArrayCache implements CacheInterface
{
    /** @var array<string, array{value: mixed, expiresAt: int|null}> */
    private array $storage = [];

    public function __construct(private readonly bool $enabled = false) {}

    public function enabled(): bool
    {
        return $this->enabled;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $entry = $this->read($key);

        return $entry !== null ? $entry['value'] : $default;
    }

    public function set(string $key, mixed $value, ?int $ttlSeconds = null): bool
    {
        if ($ttlSeconds !== null && $ttlSeconds <= 0) {
            unset($this->storage[$key]);

            return true;
        }

        $this->storage[$key] = [
            'value' => $value,
            'expiresAt' => $ttlSeconds !== null ? time() + $ttlSeconds : null,
        ];

        return true;
    }

    public function has(string $key): bool
    {
        return $this->read($key) !== null;
    }

    public function delete(string $key): bool
    {
        unset($this->storage[$key]);

        return true;
    }

    public function clear(): bool
    {
        $this->storage = [];

        return true;
    }

    public function remember(string $key, ?int $ttlSeconds, Closure $callback): mixed
    {
        $entry = $this->read($key);
        if ($entry !== null) {
            return $entry['value'];
        }

        $value = $callback();
        $this->set($key, $value, $ttlSeconds);

        return $value;
    }

    public function increment(string $key, int $by = 1): int
    {
        return (int) $this->update(
            $key,
            static fn(mixed $current): int => (int) $current + $by,
            null,
            true,
        );
    }

    public function decrement(string $key, int $by = 1): int
    {
        return $this->increment($key, -$by);
    }

    public function update(string $key, Closure $callback, ?int $ttlSeconds = null, bool $keepTtl = false): mixed
    {
        $entry = $this->read($key);

        $new = $callback($entry['value'] ?? null, $entry !== null);

        if ($keepTtl && $entry !== null) {
            $expiresAt = $entry['expiresAt'];
        } else {
            $expiresAt = $ttlSeconds !== null ? time() + $ttlSeconds : null;
        }

        $this->storage[$key] = ['value' => $new, 'expiresAt' => $expiresAt];

        return $new;
    }

    public function purgeExpired(): int
    {
        $now = time();
        $purged = 0;

        foreach ($this->storage as $key => $entry) {
            if ($entry['expiresAt'] !== null && $entry['expiresAt'] <= $now) {
                unset($this->storage[$key]);
                $purged++;
            }
        }

        return $purged;
    }

    /**
     * Lecture unique : supprime l'entrée si elle est expirée.
     *
     * @return array{value: mixed, expiresAt: int|null}|null
     */
    private function read(string $key): ?array
    {
        if (!isset($this->storage[$key])) {
            return null;
        }

        $entry = $this->storage[$key];

        if ($entry['expiresAt'] !== null && $entry['expiresAt'] <= time()) {
            unset($this->storage[$key]);

            return null;
        }

        return $entry;
    }
}
