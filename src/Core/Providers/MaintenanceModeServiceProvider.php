<?php

declare(strict_types=1);

namespace Core\Providers;

use App\Services\Installation\ConsoleCredentialsManager;
use App\Services\Installation\InstallationAccessManager;
use App\Services\Installation\InstallationThrottle;
use Core\Container\AbstractServiceProvider;
use Core\Filesystem\FileInterface;
use Core\Filesystem\FileReaderInterface;
use Core\Filesystem\FileWriterInterface;
use Core\Logging\LoggerInterface;
use Core\Maintenance\MaintenanceMode;
use Core\Middleware\MaintenanceModeMiddleware;
use Core\Security\Signer;
use Core\View\ViewFactory;

final class MaintenanceModeServiceProvider extends AbstractServiceProvider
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
        MaintenanceMode::class,
        MaintenanceModeMiddleware::class,
    ];

    public function register(): void
    {
        $this->registerMaintenanceMode();

        $this->registerMiddleware();
    }

    public function boot(): void
    {
        // Rien pour le moment.
    }

    /**
     * -----------------------------------------------------------------
     * MaintenanceMode
     * -----------------------------------------------------------------
     */
    private function registerMaintenanceMode(): void
    {
        // Maintenance
        $this->container->singleton(MaintenanceMode::class, function () {
            return new MaintenanceMode(
                $this->get(FileInterface::class),
                $this->get(FileReaderInterface::class),
                $this->get(FileWriterInterface::class),
                $this->get(LoggerInterface::class),
                $this->app()->getConfig()->getBool('maintenance.on', false),
                'maintenance.php'
            );
        });
    }
    /**
     * -----------------------------------------------------------------
     * MaintenanceModeMiddleware
     * -----------------------------------------------------------------
     */
    private function registerMiddleware(): void
    {
        // Middleware
        $this->container->singleton(MaintenanceModeMiddleware::class, function () {
            $environment = $this->get(\Core\Config\Contracts\EnvironmentInterface::class);
            $logger = $this->get(LoggerInterface::class);
            $credentials = new ConsoleCredentialsManager($environment, $logger);
            $throttle = new InstallationThrottle(ROOT_DIR . '/storage/framework/install_throttle.json', $logger);
            $access = new InstallationAccessManager(
                $environment,
                $this->app()->session(),
                $credentials,
                $throttle,
            );
            return new MaintenanceModeMiddleware(
                maintenance: $this->get(MaintenanceMode::class),
                factory: $this->get(ViewFactory::class),
                installationAccess: $access,
                signer: $this->container->has(Signer::class)
                    ? $this->make(Signer::class)
                    : null,

            );
        });
    }
}
