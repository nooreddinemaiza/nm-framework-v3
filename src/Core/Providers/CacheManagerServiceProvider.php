<?php

declare(strict_types=1);

namespace Core\Providers;

use Core\Cache\CacheInterface;
use Core\Cache\CacheManager;
use Core\Cache\FileCache;
use Core\Container\AbstractServiceProvider;
use Core\Filesystem\FileInterface;

final class CacheManagerServiceProvider extends AbstractServiceProvider
{
    /**
     * Ce provider n'est pas différé.
     */
    protected bool $defer = false;

    /**
     * Services fournis.
     *
     * @var string[]
     */
    protected array $provides = [
        CacheInterface::class,
    ];

    public function register(): void
    {
        $this->registerFileCache();
        // $this->registerCacheManager();
    }

    public function boot(): void
    {
        // Rien pour le moment.
    }

    private function registerCacheManager(): void
    {
        $this->container->singleton(CacheInterface::class, function () {

            $manager = new CacheManager(
                ''
            );
            $cache = $this->get(CacheInterface::class);
            $manager->extend(CacheInterface::class, $cache);
        });
    }
    private function registerFileCache(): void
    {
        $this->container->singleton(FileCache::class, function () {
            return new FileCache(
                $this->get(FileInterface::class)
            );
        });
        $this->container->alias(CacheInterface::class, FileCache::class);
    }
}
