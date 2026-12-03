<?php

declare(strict_types=1);

namespace Core\Database\Crud\Admin;

/**
 * Registre des ressources du panneau, à remplir au bootstrap :
 *
 *   AdminRegistry::register(
 *       AdminResource::make('users', User::class)->fields(...),
 *       AdminResource::make('posts', Post::class)->fields(...),
 *   );
 */
final class AdminRegistry
{
    /** @var array<string, AdminResource> */
    private static array $resources = [];

    private function __construct()
    {
    }

    public static function register(AdminResource ...$resources): void
    {
        foreach ($resources as $resource) {
            self::$resources[$resource->slug()] = $resource;
        }
    }

    public static function has(string $slug): bool
    {
        return isset(self::$resources[$slug]);
    }

    /**
     * @throws AdminException 404 si la ressource n'existe pas.
     */
    public static function get(string $slug): AdminResource
    {
        return self::$resources[$slug] ?? throw AdminException::notFound('Ressource');
    }

    /**
     * @return array<string, AdminResource>
     */
    public static function all(): array
    {
        return self::$resources;
    }

    /**
     * Vide le registre (tests).
     */
    public static function clear(): void
    {
        self::$resources = [];
    }
}
