<?php

declare(strict_types=1);

namespace Core\Console\Commands;

use App\Services\Installation\InstallationService;
use Core\Console\Command;
use Core\Console\Input;
use Core\Console\Output;
use Core\Services\Registry\CatalogManager;
use Core\Services\Registry\IndependentServiceManager;
use Core\Services\Registry\ServicePackageInstaller;

final class ServicePackageReinstallCommand extends Command
{
    public function __construct(
        private readonly CatalogManager $catalog,
        private readonly IndependentServiceManager $services,
        private readonly ServicePackageInstaller $installer,
        private readonly InstallationService $installation,
    ) {
    }

    public function getName(): string
    {
        return 'service:reinstall';
    }

    public function getDescription(): string
    {
        return 'Réinstaller un service; options --enable et --disable.';
    }

    public function handle(Input $input, Output $output): int
    {
        ServicePackageCommandSupport::assertActivationFlagsAreExclusive($input);
        $id = ServicePackageCommandSupport::serviceId($input, $this->getName());
        $this->catalog->synchronize();
        $manifest = ServicePackageCommandSupport::manifest($this->catalog, $input, $id, checkNewer: false);
        $wasEnabled = $this->services->isEnabled($id);
        if ($input->flag('disable') && $wasEnabled) {
            $this->services->assertCanDisable($id);
        }
        $service = $this->installer->upgrade(
            $manifest,
            $this->services,
            force: true,
            allowEnabled: true,
        );
        if ($service->components['migrations'] || $service->components['seeders']) {
            $result = $this->installation->migrateIndependentService($id, allowEnabled: true);
            $output->info(sprintf(
                'Service [%s] préparé : %d migration(s), %d seeder(s).',
                $id,
                count($result['migrations']),
                count($result['seeders'])
            ));
        }
        if ($input->flag('enable') && !$wasEnabled) {
            $this->services->enable($id);
            $wasEnabled = true;
        } elseif ($input->flag('disable') && $wasEnabled) {
            $this->services->disable($id);
            $wasEnabled = false;
        }

        $state = $wasEnabled ? 'activé' : 'désactivé';
        $output->info("Service [{$service->id}] réinstallé en version [{$service->version}] et {$state}.");

        return 0;
    }
}
