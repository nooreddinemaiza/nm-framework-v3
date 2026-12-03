<?php

declare(strict_types=1);

namespace App\Services\Installation;

use Core\Config\Contracts\EnvironmentInterface;
use Core\Exceptions\Http\FailedProcessingException;
use Core\Logging\LoggerInterface;

/**
 * Cycle de vie de l'identité console (login + hash Argon2id dans .env).
 * Indépendante de la table des utilisateurs.
 */
final class ConsoleCredentialsManager
{
    public const KEY_USERNAME = 'APP_CONSOLE_USERNAME';
    public const KEY_HASH = 'APP_CONSOLE_PASSWORD_HASH';
    public const KEY_EPOCH = 'APP_CONSOLE_EPOCH';        // change => toutes les sessions/autorisations existantes sont révoquées
    public const KEY_UPDATED_AT = 'APP_CONSOLE_UPDATED_AT';

    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789!@#%*-_+=';

    public function __construct(
        private readonly EnvironmentInterface $environment,
        private readonly ?LoggerInterface $logger = null,
    ) {}

    public function exists(): bool
    {
        $username = (string) $this->environment->get(self::KEY_USERNAME, '');
        $hash = (string) $this->environment->get(self::KEY_HASH, '');
        $epoch = (string) $this->environment->get(self::KEY_EPOCH, '');

        return $username !== ''
            && str_starts_with($hash, '$argon2id$')
            && preg_match('/^[a-f0-9]{32}$/', $epoch) === 1;
    }

    public function username(): ?string
    {
        $u = (string) $this->environment->get(self::KEY_USERNAME, '');

        return $u === '' ? null : $u;
    }

    public function epoch(): string
    {
        return (string) $this->environment->get(self::KEY_EPOCH, '');
    }

    public function updatedAt(): ?string
    {
        $v = (string) $this->environment->get(self::KEY_UPDATED_AT, '');

        return $v === '' ? null : $v;
    }

    /**
     * Génère une identité SANS l'écrire : l'appelant fusionne 'env' dans
     * son propre save() pour rester atomique avec le reste de l'opération.
     *
     * @return array{username: string, password: string, env: array<string,string>}
     */
    public function issue(): array
    {
        if (!defined('PASSWORD_ARGON2ID')) {
            throw new FailedProcessingException('Argon2id n\'est pas disponible dans cette build de PHP.');
        }

        $username = 'installer_' . bin2hex(random_bytes(5));
        $password = '';
        $max = strlen(self::ALPHABET) - 1;
        for ($i = 0; $i < 32; $i++) {
            $password .= self::ALPHABET[random_int(0, $max)];
        }

        return [
            'username' => $username,
            'password' => $password,
            'env' => [
                self::KEY_USERNAME => $username,
                self::KEY_HASH => password_hash($password, PASSWORD_ARGON2ID),
                self::KEY_EPOCH => bin2hex(random_bytes(16)),
                self::KEY_UPDATED_AT => date('c'),
            ],
        ];
    }

    /**
     * Renouvelle l'identité (récupération / dashboard). Invalide les anciennes autorisations.
     *
     * @return array{username: string, password: string}
     */
    public function rotate(): array
    {
        $issued = $this->issue();
        if (!$this->environment->merge($issued['env'])->save()) {
            throw new FailedProcessingException('Impossible d\'enregistrer les nouveaux identifiants.');
        }

        $this->logger?->notice('Console credentials were rotated.');

        return ['username' => $issued['username'], 'password' => $issued['password']];
    }

    public function rename(string $username): string
    {
        $username = trim($username);
        if (preg_match('/^[A-Za-z0-9._-]{3,120}$/', $username) !== 1) {
            throw new FailedProcessingException('Le login doit contenir 3 à 120 caractères alphanumériques, points, tirets ou soulignés.');
        }
        if (!$this->exists()) {
            throw new FailedProcessingException('Aucune identité console ne peut être modifiée.');
        }
        if ($this->username() === $username) {
            throw new FailedProcessingException('Le nouveau login est identique au login actuel.');
        }

        $saved = $this->environment->merge([
            self::KEY_USERNAME => $username,
            self::KEY_EPOCH => bin2hex(random_bytes(16)),
            self::KEY_UPDATED_AT => date('c'),
        ])->save();
        if (!$saved) {
            throw new FailedProcessingException('Impossible d’enregistrer le nouveau login console.');
        }

        $this->logger?->notice('Console login was changed.');

        return $username;
    }

    /** Révoque toutes les sessions d'installation sans changer les identifiants. */
    public function revokeSessions(): bool
    {
        $saved = $this->environment->merge([self::KEY_EPOCH => bin2hex(random_bytes(16))])->save();
        if ($saved) {
            $this->logger?->notice('Console sessions were revoked.');
        }

        return $saved;
    }

    public function verify(string $username, string $password): bool
    {
        $stored = (string) $this->environment->get(self::KEY_USERNAME, '');
        $hash = (string) $this->environment->get(self::KEY_HASH, '');

        // Toujours exécuter un password_verify pour ne pas révéler si le login existe par le timing.
        $passwordOk = password_verify($password, $hash !== '' ? $hash : password_hash('dummy', PASSWORD_ARGON2ID));
        $userOk = $stored !== '' && hash_equals($stored, $username);

        return $userOk && $passwordOk && $hash !== '';
    }
}
