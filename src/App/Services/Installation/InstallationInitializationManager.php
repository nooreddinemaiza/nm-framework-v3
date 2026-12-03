<?php

declare(strict_types=1);

namespace App\Services\Installation;

use Core\Config\Contracts\EnvironmentInterface;
use Core\Exceptions\Http\FailedProcessingException;
use Core\Logging\LoggerInterface;

/** Initialisation obligatoire via CLI : maintenance + état + identité console, en UN seul save() .env. */
final class InstallationInitializationManager
{
    public const KEY_INITIALIZED = 'INSTALL_INITIALIZED';
    public const KEY_MAINTENANCE = 'MAINTENANCE_ON';

    public function __construct(
        private readonly EnvironmentInterface $environment,
        private readonly ConsoleCredentialsManager $credentials,
        private readonly InstallationLock $lock,
        private readonly string $envFilePath,
        private readonly ?LoggerInterface $logger = null,
    ) {}

    /** @return array{username: string, password: string} */
    public function init(): array
    {
        if (PHP_SAPI !== 'cli') {
            throw new FailedProcessingException('L\'initialisation ne peut être exécutée que depuis le serveur (CLI).');
        }

        return $this->lock->run(function (): array {
            if ($this->environment->getBool('APP_INSTALLED', false)) {
                throw new FailedProcessingException('L\'application est déjà installée.');
            }
            if ($this->environment->has(self::KEY_INITIALIZED)) {
                throw new FailedProcessingException('Initialisation déjà effectuée. Identifiants perdus ? php bin/console console:credentials:reset');
            }
            if (
                !is_file($this->envFilePath)
                || !is_readable($this->envFilePath)
                || !is_writable($this->envFilePath)
            ) {
                throw new FailedProcessingException("Le fichier .env est absent, illisible ou non inscriptible : {$this->envFilePath}");
            }
            if (!defined('PASSWORD_ARGON2ID')) {
                throw new FailedProcessingException('Argon2id est requis.');
            }

            $issued = $this->credentials->issue();

            $saved = $this->environment->merge($issued['env'] + [
                self::KEY_INITIALIZED => 'true',
                self::KEY_MAINTENANCE => 'true',
            ])->save();

            if (!$saved) {
                throw new FailedProcessingException('Échec de l\'enregistrement : aucune identité n\'a été créée.');
            }

            $this->logger?->notice('Application installation was initialized from the CLI.');

            return ['username' => $issued['username'], 'password' => $issued['password']];
        });
    }
}
