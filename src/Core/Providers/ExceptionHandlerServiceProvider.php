<?php

declare(strict_types=1);

namespace Core\Providers;

use Core\Config\Contracts\EnvironmentInterface;
use Core\Container\AbstractServiceProvider;
use Core\Debug\Debugger;
use Core\Debug\ErrorPageRenderer;
use Core\Exceptions\ExceptionHandler;
use Core\Exceptions\ExceptionHandlerInterface;
use Core\Logging\LoggerInterface;
use Core\View\ViewFactory;
use Throwable;

final class ExceptionHandlerServiceProvider extends AbstractServiceProvider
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
        ExceptionHandlerInterface::class,
    ];

    public function register(): void
    {
        $this->registerExceptionHandler();
    }

    public function boot(): void
    {
        // Rien pour le moment.
    }

    private function registerExceptionHandler(): void
    {
        $this->container->singleton(
            ExceptionHandlerInterface::class,
            function () {
                $debug = $this->app()->config(
                    'app.debug',
                    app()->environment()->getBool('APP_DEBUG', false)
                );

                $logger = null;

                if ($this->container->has(LoggerInterface::class)) {
                    $logger = $this->make(LoggerInterface::class);
                }

                /**
                 * Ne jamais empêcher la création du ExceptionHandler
                 * parce que ViewFactory ne peut pas être résolue.
                 */
                $views = null;

                try {

                    if ($this->container->has(ViewFactory::class)) {
                        $views = $this->make(ViewFactory::class);
                    }
                } catch (Throwable) {
                    $views = null;
                }

                $handler = new ExceptionHandler(
                    logger: $logger,
                    views: $views,
                    debug: $debug,
                    debugger: new Debugger(
                        $debug,
                        new ErrorPageRenderer()
                    )
                );
                return $handler;
            }
        );
    }
}
