<?php

declare(strict_types=1);

namespace Core\Console\Commands;

use Core\Console\Command;
use Core\Console\Input;
use Core\Console\Output;
use Core\Services\Registry\IndependentServiceManager;
use Core\Services\Registry\RegistryException;

final class ServicePackageRemoveCommand extends Command
{
    public function __construct(private readonly IndependentServiceManager $services)
    {
    }

    public function getName(): string
    {
        return 'service:remove';
    }

    public function getDescription(): string
    {
        return 'Supprimer les fichiers d’un service; --force le désactive automatiquement.';
    }

    public function handle(Input $input, Output $output): int
    {
        $id = $input->argument(0);
        if ($id === null || preg_match('/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/', $id) !== 1) {
            throw new RegistryException('Usage : service:remove <identifiant>.');
        }
        $this->services->remove($id, force: $input->flag('force'));
        $output->info("Fichiers du service [{$id}] supprimés.");

        return 0;
    }
}
