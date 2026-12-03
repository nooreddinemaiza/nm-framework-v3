<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\ConsoleAuthenticator;
use App\Services\Installation\InstallationLock;
use App\Services\Installation\InstallationService;
use Core\Console\{Command, Input, Output};

/**
 * Reprend l'installation à l'étape enregistrée (même état .env que le Web).
 * Étapes exécutables en CLI : migration, seeders (--skip pour passer).
 * Les étapes à formulaire (application, base, mail, websocket, admin) → Web.
 */
final class InstallationContinueCommand extends Command
{
    public function __construct(
        private readonly InstallationService $installer,
        private readonly ConsoleAuthenticator $auth,
        private readonly InstallationLock $lock,
    ) {}

    public function getName(): string { return 'install:continue'; }
    public function getDescription(): string { return 'Reprend l\'installation à la dernière étape validée (auth requise).'; }

    public function handle(Input $input, Output $output): int
    {
        if ($this->installer->isComplete() || !$this->installer->environment()->has('INSTALL_INITIALIZED')) {
            $output->error('Installation non initialisée ou déjà terminée.');

            return 1;
        }
        if (!$this->auth->authenticate($output)) {
            return 1;
        }

        return $this->lock->run(function () use ($input, $output): int {
            $env = $this->installer->environment();

            while (true) {
                $step = $this->installer->currentStep();
                $output->line("Étape courante : {$step}");

                switch ($step) {
                    case 'migration':
                        if ($input->flag('skip')) {
                            $env->merge(['MIGRATION_SKIPPED' => 'true', 'SEEDING_SKIPPED' => 'true'])->save();
                            break;
                        }
                        $ran = $this->installer->migrate();
                        $env->merge(['MIGRATION_DONE' => 'true'])->save();
                        $output->info(count($ran) . ' migration(s) exécutée(s).');
                        break;

                    case 'seeders':
                        if ($input->flag('skip')) {
                            $env->set('SEEDING_SKIPPED', 'true')->save();
                            break;
                        }
                        $seeded = $this->installer->seed();
                        $env->set('SEEDING_DONE', 'true')->save();
                        $output->info(count($seeded) . ' seeder(s) exécuté(s).');
                        break;

                    default:
                        $output->warn("L'étape « {$step} » se poursuit via le Web : php bin/console install:web");

                        return 0;
                }
            }
        });
    }
}
