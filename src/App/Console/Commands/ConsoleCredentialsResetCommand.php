<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Installation\{ConsoleCredentialsManager, InstallationLock, InstallationThrottle};
use Core\Console\{Command, Input, Output, Prompt};

/** Récupération depuis le serveur uniquement. N'altère ni l'état d'installation ni les services. */
final class ConsoleCredentialsResetCommand extends Command
{
    public function __construct(
        private readonly ConsoleCredentialsManager $credentials,
        private readonly InstallationThrottle $throttle,
        private readonly InstallationLock $lock,
        private readonly Prompt $prompt,
    ) {}

    public function getName(): string { return 'console:credentials:reset'; }
    public function getDescription(): string { return 'Génère de nouveaux identifiants console (récupération).'; }

    public function handle(Input $input, Output $output): int
    {
        if (PHP_SAPI !== 'cli') {
            return 1;
        }
        if (!$this->credentials->exists()) {
            $output->error('Aucune identité console à renouveler. Lancez : php bin/console install:init');

            return 1;
        }
        if (!$input->flag('force') && !$this->prompt->confirm('Les anciens identifiants et sessions seront invalidés. Continuer ?')) {
            return 1;
        }

        $new = $this->lock->run(function (): array {
            $new = $this->credentials->rotate(); // met à jour .env + nouvelle époque (révocation)
            $this->throttle->clear();

            return $new;
        });

        $output->line('Username: ' . $new['username']);
        $output->line('Password: ' . $new['password']);
        $output->warn('Affichés une seule fois. Aucun secret n\'est journalisé.');

        return 0;
    }
}
