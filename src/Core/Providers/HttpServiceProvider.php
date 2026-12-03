<?php
declare(strict_types=1);

namespace Core\Providers;

use Core\Container\AbstractServiceProvider;
use Core\Http\Request;
use Core\Http\RequestHandlerInterface;
use Core\Routing\Router;

final class HttpServiceProvider extends AbstractServiceProvider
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
        RequestHandlerInterface::class,
        Request::class,
        Router::class,
    ];

    public function register(): void
    {
        $this->registerRequestHandlerInterface();

        $this->registerRequest();
    }

    public function boot(): void
    {
        // Rien pour le moment.
    }

    /**
     * -----------------------------------------------------------------
     * RequestHandlerInterface
     * -----------------------------------------------------------------
     */
    private function registerRequestHandlerInterface(): void
    {
        $this->container->singleton(RequestHandlerInterface::class, function () {
            $router = new Router($this->container);
            return $router;
        });
    }
    /**
     * -----------------------------------------------------------------
     * Request
     * -----------------------------------------------------------------
     */
    private function registerRequest(): void
    {
        $this->container->singleton(Request::class, function () {
            return Request::fromGlobals();
        });
    }
}
