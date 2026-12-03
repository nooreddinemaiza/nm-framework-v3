<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Installation\InstallationService;
use Core\Console\Command;
use Core\Console\Input;
use Core\Console\Output;
use Core\Services\Registry\RegistryException;

final class IndependentServiceRollbackCommand extends Command
{
    public function __construct(private readonly InstallationService $installation)
    {
    }

    public function getName(): string
    {
        return 'service:migrate:rollback';
    }

    public function getDescription(): string
    {
        return 'Annuler les migrations d’un service (option --confirm obligatoire).';
    }

    public function handle(Input $input, Output $output): int
    {
        $id = $input->argument(0);
        if ($id === null || strlen($id) > 64 || preg_match('/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/', $id) !== 1) {
            throw new RegistryException('Usage : service:migrate:rollback <identifiant> --confirm.');
        }
        if (!$input->flag('confirm')) {
            throw new RegistryException('Cette opération peut supprimer des données; ajoutez --confirm pour continuer.');
        }
        $migrations = $this->installation->rollbackIndependentServiceMigrations($id);
        $output->warn(sprintf('Migrations du service [%s] annulées : %d.', $id, count($migrations)));
        foreach ($migrations as $migration) {
            $output->line('  ' . $migration);
        }

        return 0;
    }
}
