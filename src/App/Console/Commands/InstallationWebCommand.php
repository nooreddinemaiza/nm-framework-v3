<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Installation\ConsoleCredentialsManager;
use App\Services\Installation\InstallationLock;
use App\Services\Installation\InstallationService;
use Core\Console\{Command, Input, Output};

/** CLI → Web : vérifie l'état, révoque les sessions Web existantes (ré-authentification obligatoire), affiche l'URL. */
final class InstallationWebCommand extends Command
{
    public function __construct(
        private readonly InstallationService $installer,
        private readonly ConsoleCredentialsManager $credentials,
        private readonly InstallationLock $lock,
    ) {}

    public function getName(): string { return 'install:web'; }
    public function getDescription(): string { return 'Passe de la CLI au navigateur (authentification Web requise).'; }

    public function handle(Input $input, Output $output): int
    {
        $env = $this->installer->environment();
        if (!$env->has('INSTALL_INITIALIZED') || $this->installer->isComplete()) {
            $output->error('Installation non initialisée ou déjà terminée.');

            return 1;
        }

        $revoked = $this->lock->run(fn (): bool => $this->credentials->revokeSessions());
        if (!$revoked) {
            $output->error('Impossible de révoquer les sessions Web existantes.');
            return 1;
        }
        $output->info('Sessions Web révoquées. Étape courante : ' . $this->installer->currentStep());
        $output->line('URL : ' . rtrim((string) $env->get('APP_URL', 'https://example.com'), '/') . '/?stat=install');

        return 0;
    }
}
