<?php

declare(strict_types=1);

namespace Core\Console\Commands;

use Core\Console\Command;
use Core\Console\Input;
use Core\Console\Output;
use Core\Services\Registry\IndependentServiceManager;
use Core\Services\Registry\RegistryException;

final class ServiceActivationCommand extends Command
{
    public function __construct(
        private readonly IndependentServiceManager $services,
        private readonly bool $enable,
    ) {
    }

    public function getName(): string
    {
        return $this->enable ? 'service:enable' : 'service:disable';
    }

    public function getDescription(): string
    {
        return $this->enable
            ? 'Activer un service indépendant installé.'
            : 'Désactiver un service indépendant pour les prochains démarrages.';
    }

    public function handle(Input $input, Output $output): int
    {
        $id = $input->argument(0);
        if ($id === null || preg_match('/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/', $id) !== 1) {
            throw new RegistryException('Usage : ' . $this->getName() . ' <identifiant>.');
        }
        if ($this->enable) {
            $this->services->enable($id);
            $output->info("Service [{$id}] activé pour les prochains démarrages.");
        } else {
            $this->services->disable($id);
            $output->info("Service [{$id}] désactivé pour les prochains démarrages.");
        }

        return 0;
    }
}
