<?php

declare(strict_types=1);

namespace Core\Database\Stats;

use Closure;
use Core\Cache\CacheInterface;
use Core\Database\Model;
use Core\Database\Stats\Admin\StatsRegistry;
use Core\Database\Stats\Cache\StatsCache;

final class Stats
{
    /** @var array<class-string<Model>, StatsService> */
    private static array $services = [];
    /** @var array<class-string<Model>, Closure(StatsService): mixed> */
    private static array $definitions = [];
    private static ?StatsCache $cache = null;

    private function __construct()
    {
    }

    /** @param class-string<Model> $model */
    public static function for(string $model): StatsService
    {
        $model = ltrim($model, '\\');
        if (isset(self::$services[$model])) {
            return self::$services[$model];
        }
        if (!is_subclass_of($model, Model::class)) {
            throw new InvalidStatsDefinition("Le modèle {$model} doit étendre " . Model::class . '.');
        }
        $service = new StatsService($model);
        if (isset(self::$definitions[$model])) {
            (self::$definitions[$model])($service);
        }

        return self::$services[$model] = $service;
    }

    /** @param class-string<Model> $model */
    public static function fresh(string $model): StatsService
    {
        $model = ltrim($model, '\\');
        if (!is_subclass_of($model, Model::class)) {
            throw new InvalidStatsDefinition("Le modèle {$model} doit étendre " . Model::class . '.');
        }
        $service = new StatsService($model);
        if (isset(self::$definitions[$model])) {
            (self::$definitions[$model])($service);
        }

        return $service;
    }

    /** @param class-string<Model> $model */
    public static function define(string $model, Closure $configure): void
    {
        $model = ltrim($model, '\\');
        self::$definitions[$model] = $configure;
        unset(self::$services[$model]);
    }

    public static function useCache(CacheInterface $cache): void
    {
        self::$cache = new StatsCache($cache);
    }

    public static function cache(): ?StatsCache
    {
        return self::$cache;
    }

    public static function flush(?string $resource = null): void
    {
        self::$cache?->flush($resource);
    }

    public static function clear(): void
    {
        self::$services = [];
        self::$definitions = [];
        self::$cache = null;
        StatsRegistry::clear();
    }
}
