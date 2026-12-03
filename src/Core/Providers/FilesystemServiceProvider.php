<?php

declare(strict_types=1);

namespace Core\Providers;

use Core\Container\AbstractServiceProvider;
use Core\Filesystem\File;
use Core\Filesystem\FileInterface;
use Core\Filesystem\FileReader;
use Core\Filesystem\FileReaderInterface;
use Core\Filesystem\FileWriter;
use Core\Filesystem\FileWriterInterface;
use Core\Logging\LoggerInterface;
use Core\Support\Asset\AssetConfig;
use Core\Support\Asset\AssetManager;

final class FilesystemServiceProvider extends AbstractServiceProvider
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
        FileInterface::class,
        FileReaderInterface::class,
        FileWriterInterface::class,
    ];

    public function register(): void
    {
        $this->registerFile();

        $this->registerFileReader();

        $this->registerFileWriter();

        $this->container->instance(
            'files',
            $this->container->get(FileInterface::class)
        );
        $this->registerAssetManager();
    }

    public function boot(): void
    {
        // Rien pour le moment.
    }

    /**
     * -----------------------------------------------------------------
     * File
     * -----------------------------------------------------------------
     */

    private function registerFile(): void
    {
        $this->singleton(FileInterface::class, function () {

            $app = $this->app();

            $logger = $this->has(LoggerInterface::class)
                ? $this->make(LoggerInterface::class)
                : null;

            return new File(
                $app->getBasePath(),
                [
                    'paths' => array_merge(
                        [
                            'config'    => 'config',
                            'storage'   => 'storage',
                            'public'    => 'public',
                            'logs'      => 'storage/logs',
                            'log'       => 'storage/logs',
                            'archive'   => 'storage/logs/archive',
                            'backup'    => 'storage/backup',
                            'cache'     => 'storage/cache',
                            'templates' => 'storage/templates',
                        ],
                        $app->config('filesystem.paths', [])
                    ),

                    'cache_enabled' => $app->config(
                        'filesystem.cache_enabled',
                        false
                    ),

                    'chunk_size' => $app->config(
                        'filesystem.chunk_size',
                        8192
                    ),

                    'reserved_types' => $app->config(
                        'filesystem.reserved_types',
                        []
                    ),
                ],
                $logger,
                $this->container
            );
        });
    }

    /**
     * -----------------------------------------------------------------
     * FileReader
     * -----------------------------------------------------------------
     */

    private function registerFileReader(): void
    {
        $this->singleton(FileReaderInterface::class, function () {

            return new FileReader(
                $this->make(FileInterface::class),

                $this->has(LoggerInterface::class)
                    ? $this->make(LoggerInterface::class)
                    : null
            );
        });
    }

    /**
     * -----------------------------------------------------------------
     * FileWriter
     * -----------------------------------------------------------------
     */

    private function registerFileWriter(): void
    {
        $this->singleton(FileWriterInterface::class, function () {

            return new FileWriter(
                $this->make(FileInterface::class),

                $this->has(LoggerInterface::class)
                    ? $this->make(LoggerInterface::class)
                    : null
            );
        });
    }
    /**
     * -----------------------------------------------------------------
     * AssetManager
     * -----------------------------------------------------------------
     */

    private function registerAssetManager(): void
    {

        $this->singleton(AssetManager::class, function () {
            /**
             * @var FileInterface $files
             */
            $files = app()->get(FileInterface::class);
            $files->setPath('css', 'public/assets/css');
            $files->setPath('js', 'public/assets/js');
            $files->setPath('image', 'public/assets/images');
            return AssetManager::create(
                files: $files,
                reader: app()->get(FileReaderInterface::class),
                config: new AssetConfig(cacheMaxAge: 604800),
            );
        });
    }
}
