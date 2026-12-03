<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Installation\InstallationService;
use Core\Console\Command;
use Core\Console\Input;
use Core\Console\Output;
use Core\Services\Registry\RegistryException;

final class IndependentServiceMigrateCommand extends Command
{
    public function __construct(private readonly InstallationService $installation)
    {
    }

    public function getName(): string
    {
        return 'service:migrate';
    }

    public function getDescription(): string
    {
        return 'Exécuter les migrations et seeders d’un service installé et désactivé.';
    }

    public function handle(Input $input, Output $output): int
    {
        $id = $input->argument(0);
        if ($id === null || strlen($id) > 64 || preg_match('/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/', $id) !== 1) {
            throw new RegistryException('Usage : service:migrate <identifiant>.');
        }
        $result = $this->installation->migrateIndependentService($id);
        $output->info(sprintf(
            'Service [%s] préparé : %d migration(s), %d seeder(s).',
            $id,
            count($result['migrations']),
            count($result['seeders'])
        ));
        foreach ($result['migrations'] as $migration) {
            $output->line('  Migration : ' . $migration);
        }
        foreach ($result['seeders'] as $seeder) {
            $output->line('  Seeder : ' . $seeder);
        }

        return 0;
    }
}
