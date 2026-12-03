<?php

declare(strict_types=1);

namespace Core\Database\Stats\Cache;

use Closure;
use Core\Cache\CacheInterface;

final class StatsCache
{
    private const PREFIX = 'framework:stats:v1:';

    public function __construct(private readonly CacheInterface $cache)
    {
    }

    public function remember(string $key, int $ttl, Closure $callback): mixed
    {
        if ($ttl <= 0) {
            return $callback();
        }
        $scope = explode(':', $key, 2)[0];
        $version = (int) $this->cache->get(self::PREFIX . 'version:' . $scope, 1);
        $globalVersion = (int) $this->cache->get(self::PREFIX . 'version:all', 1);

        return $this->cache->remember(self::PREFIX . $scope . ':' . $globalVersion . ':' . $version . ':' . hash('sha256', $key), $ttl, $callback);
    }

    public function flush(?string $scope = null): void
    {
        $key = self::PREFIX . 'version:' . ($scope ?? '*');
        $this->cache->set($key, (int) $this->cache->get($key, 1) + 1);
        if ($scope === null) {
            $this->cache->set(self::PREFIX . 'version:all', (int) $this->cache->get(self::PREFIX . 'version:all', 1) + 1);
        }
    }
}
