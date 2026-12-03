<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\ConsoleAuthenticator;
use App\Services\Installation\InstallationLock;
use Core\Config\Contracts\EnvironmentInterface;
use Core\Console\Command;
use Core\Console\Input;
use Core\Console\Output;
use Core\Console\Prompt;
use Core\Logging\LoggerInterface;

final class AppMaintenanceCommand extends Command
{
    public function __construct(
        private readonly EnvironmentInterface $environment,
        private readonly ConsoleAuthenticator $auth,
        private readonly InstallationLock $lock,
        private readonly Prompt $prompt,
        private readonly LoggerInterface $logger,
    ) {}

    public function getName(): string
    {
        return 'app:maintenance';
    }

    public function getDescription(): string
    {
        return 'Active ou désactive la maintenance après l’installation.';
    }

    public function handle(Input $input, Output $output): int
    {
        if (PHP_SAPI !== 'cli') {
            $output->error('Cette commande est réservée à la console du serveur.');
            return 1;
        }

        if (
            !$this->environment->getBool('APP_INSTALLED', false)
            || $this->environment->has('INSTALL_INITIALIZED')
        ) {
            $output->error('La maintenance ne peut être modifiée qu’après la fin de l’installation.');
            return 1;
        }

        if ($input->flag('enable') && $input->flag('disable')) {
            $output->error('Choisissez --enable ou --disable, pas les deux.');
            return 1;
        }

        if (!$this->auth->authenticate($output)) {
            return 1;
        }

        $enabled = $input->flag('enable')
            || (!$input->flag('disable') && $this->prompt->confirm('Activer le mode maintenance ?'));

        $this->lock->run(function () use ($enabled, $output): void {
            $this->environment->reload();
            if (
                !$this->environment->getBool('APP_INSTALLED', false)
                || $this->environment->has('INSTALL_INITIALIZED')
            ) {
                throw new \RuntimeException('L’état de l’installation a changé pendant la commande.');
            }

            if (!$this->environment->set('MAINTENANCE_ON', $enabled ? 'true' : 'false')->save()) {
                throw new \RuntimeException('Impossible d’enregistrer le mode maintenance.');
            }

            $this->logger->notice('Maintenance mode was changed from the console.', [
                'enabled' => $enabled,
            ]);
            $output->info($enabled ? 'Maintenance activée.' : 'Maintenance désactivée.');
        });

        return 0;
    }
}
