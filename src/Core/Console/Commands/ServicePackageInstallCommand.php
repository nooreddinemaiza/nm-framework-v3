<?php

declare(strict_types=1);

namespace Core\Console\Commands;

use Core\Console\Command;
use Core\Console\Input;
use Core\Console\Output;
use Core\Services\Registry\CatalogManager;
use Core\Services\Registry\IndependentServiceManager;
use Core\Services\Registry\ServicePackageInstaller;
use App\Services\Installation\InstallationService;

final class ServicePackageInstallCommand extends Command
{
    public function __construct(
        private readonly CatalogManager $catalog,
        private readonly ServicePackageInstaller $installer,
        private readonly IndependentServiceManager $services,
        private readonly InstallationService $installation,
    ) {
    }

    public function getName(): string
    {
        return 'service:install';
    }

    public function getDescription(): string
    {
        return 'Installer un paquet; options --check-newer, --migrate, --enable, --disable et --version=...';
    }

    public function handle(Input $input, Output $output): int
    {
        ServicePackageCommandSupport::assertActivationFlagsAreExclusive($input);
        $id = ServicePackageCommandSupport::serviceId($input, $this->getName());
        $manifest = ServicePackageCommandSupport::manifest($this->catalog, $input, $id);

        $service = $this->installer->install($manifest);
        if ($input->flag('migrate') && ($service->components['migrations'] || $service->components['seeders'])) {
            $result = $this->installation->migrateIndependentService($id);
            $output->info(sprintf(
                'Service [%s] préparé : %d migration(s), %d seeder(s).',
                $id,
                count($result['migrations']),
                count($result['seeders'])
            ));
        }
        if ($input->flag('enable')) {
            $this->services->enable($id);
            $output->info("Service [{$id}] activé pour les prochains démarrages.");
        } else {
            $output->info("Service [{$service->id}] version [{$service->version}] installé et désactivé.");
        }

        return 0;
    }
}
