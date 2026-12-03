<?php

declare(strict_types=1);

namespace Core\Providers;

use Core\Container\AbstractServiceProvider;
use Core\Filesystem\FileInterface;
use Core\Http\Request;
use Core\Support\Asset\AssetManager;
use Core\View\Cache\FileTemplateCache;
use Core\View\Cache\TemplateCacheInterface;
use Core\View\PhpEngine;
use Core\View\TemplateCompiler;
use Core\View\TemplateEngine;
use Core\View\ViewFactory;
use Core\View\ViewFinder;

final class ViewServiceProvider extends AbstractServiceProvider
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
        ViewFactory::class,
        PhpEngine::class,
        TemplateEngine::class,
        TemplateCacheInterface::class,
        TemplateCompiler::class,
    ];

    public function register(): void
    {
        $this->registerFileTemplateCache();
        $this->registerTemplateCompiler();
        $this->registerViewFactory();
        $this->registerPhpEngine();
        $this->registerTemplateEngine();
    }

    public function boot(): void {}

    private function registerViewFactory(): void
    {
        $this->container->singleton(
            ViewFactory::class,
            function () {
                /**
                 * @var FileInterface $files
                 */
                $files = $this->get(FileInterface::class);

                $files->createDirectory('templates');
                if ($files->createDirectory('cache')) {
                    if (!$files->hasPath('view_cache')) {
                        $files->setPath(
                            'view_cache',
                            'storage/cache/templates'
                        );
                    }
                }

                if (!$files->hasPath('partials')) {
                    $files->setPath(
                        'partials',
                        'storage/templates/partials'
                    );
                }
                if (!$files->hasPath('layouts')) {
                    $files->setPath(
                        'layouts',
                        'storage/templates/layouts'
                    );
                }
                if (!$files->hasPath('components')) {
                    $files->setPath(
                        'components',
                        'storage/templates/components'
                    );
                }
                if (!$files->hasPath('views')) {
                    $files->setPath(
                        'views',
                        'storage/templates/views'
                    );
                }

                return new ViewFactory(

                    new ViewFinder([
                        $files->getDirectoryPath('templates'),
                        $files->getDirectoryPath('views'),
                        $files->getDirectoryPath('partials'),
                        $files->getDirectoryPath('layouts'),
                        $files->getDirectoryPath('components'),
                    ]),
                    $this->get(AssetManager::class),
                    Request::fromGlobals(),
                    $this->make(TemplateEngine::class),

                    $this->make(PhpEngine::class)

                );
            }
        );
    }
    private function registerPhpEngine(): void
    {
        $this->container->singleton(
            PhpEngine::class,
            PhpEngine::class
        );
    }
    private function registerTemplateEngine(): void
    {
        $this->container->singleton(
            TemplateEngine::class,
            function () {
                return new TemplateEngine(
                    $this->make(TemplateCompiler::class)
                );
            }
        );
    }
    private function registerFileTemplateCache(): void
    {
        $this->container->singleton(TemplateCacheInterface::class, function () {
            $enabled = $this->app()->environment()->getBool('APP_CACHE', $this->app()->config('env') === 'production');
            $path = $this->get(FileInterface::class)->getDirectoryPath('view_cache');
            $templateCacheManager = new FileTemplateCache($path, $enabled);
            return $templateCacheManager;
        });
    }
    private function registerTemplateCompiler(): void
    {
        $this->container->singleton(
            TemplateCompiler::class,
            function () {
                return new TemplateCompiler(
                    $this->make(TemplateCacheInterface::class)
                );
            }
        );
    }
}
