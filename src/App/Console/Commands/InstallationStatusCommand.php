<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Installation\InstallationService;
use Core\Console\{Command, Input, Output};

/** Informative, sans secret : accessible sans authentification. */
final class InstallationStatusCommand extends Command
{
    public function __construct(private readonly InstallationService $installer) {}

    public function getName(): string { return 'install:status'; }
    public function getDescription(): string { return 'Affiche l\'état de l\'installation.'; }

    public function handle(Input $input, Output $output): int
    {
        $env = $this->installer->environment();
        $progress = $this->installer->progress();
        $output->line('Initialisée  : ' . ($progress['initialized'] ? 'oui' : 'non'));
        $output->line('Installée    : ' . ($progress['installed'] ? 'oui' : 'non'));
        $maintenance = $env->getBool('MAINTENANCE_ON', $env->getBool('APP_MAINTENANCE', false));
        $output->line('Maintenance  : ' . ($maintenance ? 'activée' : 'désactivée'));
        if (!$progress['installed']) {
            $output->line('Étape        : ' . $progress['current_step']);
            foreach ($progress['steps'] as $name => $state) {
                $status = !$state['complete'] ? 'en attente' : ($state['skipped'] ? 'passée' : 'terminée');
                $output->line("  {$name}: {$status}");
            }
        }

        return 0;
    }
}
