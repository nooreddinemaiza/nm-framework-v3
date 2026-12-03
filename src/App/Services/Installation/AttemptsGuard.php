<?php

declare(strict_types=1);

namespace App\Services\Installation;

use Core\Exceptions\InvalidCredentianlsException;
use Core\Http\SessionInterface;

/**
 * Petit garde-fou de rate-limiting réutilisable, basé sur les
 * compteurs de tentatives de session. Extrait de la méthode privée
 * `attempts()` du contrôleur d'installation pour être réutilisable
 * ailleurs (login, reset de mot de passe, etc.).
 */
final class AttemptsGuard
{
    public function __construct(private readonly SessionInterface $session)
    {
    }

    /**
     * Incrémente le compteur de tentatives pour $key et lève une
     * exception si la limite est atteinte.
     *
     * @param string $blockedMessage format sprintf avec un %d pour le nombre de minutes restantes
     * @throws InvalidCredentianlsException
     */
    public function hit(string $key, int $maxAttempts, int $windowSeconds, string $blockedMessage): void
    {
        $attempts = $this->session->incrementAttempt($key, $maxAttempts, $windowSeconds);

        if ($attempts['blocked']) {
            $minutes = (int) ceil($attempts['remaining_time'] / 60);
            throw new InvalidCredentianlsException(errors: [
                'error' => sprintf($blockedMessage, $minutes),
            ]);
        }
    }

    public function reset(string $key): void
    {
        $this->session->resetAttempts($key);
    }
}
