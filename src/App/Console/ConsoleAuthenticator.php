<?php

declare(strict_types=1);

namespace App\Console;

use App\Services\Installation\ConsoleCredentialsManager;
use App\Services\Installation\InstallationThrottle;
use Core\Console\Output;
use Core\Console\Prompt;
use Core\Exceptions\InvalidCredentianlsException;

/** Authentification CLI centralisée : toutes les commandes protégées passent par ici. */
final class ConsoleAuthenticator
{
    private const TRIES = 3;

    public function __construct(
        private readonly ConsoleCredentialsManager $credentials,
        private readonly InstallationThrottle $throttle,
        private readonly Prompt $prompt,
    ) {}

    public function authenticate(Output $output): bool
    {
        if (!$this->credentials->exists()) {
            $output->error('Aucune identité console. Lancez : php bin/console install:init');

            return false;
        }

        $output->line('Authentification console requise.');
        for ($i = 0; $i < self::TRIES; $i++) {
            try {
                $this->throttle->assertAllowed(['cli']);
            } catch (InvalidCredentianlsException $e) {
                $output->error($e->getErrors()['error'] ?? 'Trop de tentatives.');

                return false;
            }

            $username = $this->prompt->ask('Username: ');
            $password = $this->prompt->secret('Password: ');

            if ($this->credentials->verify($username, $password)) {
                $this->throttle->recordSuccess(['cli']);

                return true;
            }
            $this->throttle->recordFailure(['cli']);
            $output->error('Identifiants invalides.');
        }

        return false;
    }
}
