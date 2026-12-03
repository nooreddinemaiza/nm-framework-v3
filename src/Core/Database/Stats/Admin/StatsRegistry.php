<?php

declare(strict_types=1);

namespace Core\Database\Stats\Admin;

final class StatsRegistry
{
    /** @var array<string, StatsResource> */
    private static array $resources = [];

    private function __construct()
    {
    }

    public static function register(StatsResource ...$resources): void
    {
        foreach ($resources as $resource) {
            self::$resources[$resource->slug()] = $resource;
        }
    }

    /** @return array<string, StatsResource> */
    public static function all(): array
    {
        return self::$resources;
    }

    public static function get(string $slug): StatsResource
    {
        return self::$resources[$slug] ?? throw new \OutOfBoundsException("Ressource de statistiques inconnue : {$slug}.");
    }

    public static function clear(): void
    {
        self::$resources = [];
    }
}
