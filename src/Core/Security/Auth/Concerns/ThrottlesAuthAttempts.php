<?php

declare(strict_types=1);

namespace Core\Security\Auth\Concerns;

use App\Models\LoginLog;
use Core\Exceptions\InvalidCredentianlsException;
use Core\Http\SessionInterface;

/**
 * Logique commune de protection contre le brute force pour les flux
 * sensibles (restauration de compte, réinitialisation de mot de passe...).
 *
 * Deux mécanismes, volontairement séparés :
 *  - throttleByKey()   : limiteur par clé de session, propre à chaque étape
 *                        du flux (identify / secret / finalize...), pour ne
 *                        pas mélanger les compteurs entre étapes.
 *  - guardIpThrottle() : limiteur global par IP, basé sur les échecs déjà
 *                        journalisés dans LoginLog. Il ne journalise RIEN
 *                        lui-même : c'est au code appelant d'enregistrer le
 *                        résultat réel (succès ou raison précise de l'échec)
 *                        une fois l'issue connue.
 */
trait ThrottlesAuthAttempts
{
    protected function throttleByKey(
        SessionInterface $session,
        string $key,
        int $maxAttempts,
        int $windowSeconds,
        string $message = 'Trop de tentatives invalides'
    ): void {
        $attempts = $session->incrementAttempt($key, $maxAttempts, $windowSeconds);

        if ($attempts['blocked']) {
            $minutes = (int) ceil($attempts['remaining_time'] / 60);
            throw new InvalidCredentianlsException(errors: [
                'credentials' => "{$message}, réessayer après {$minutes} minutes",
            ]);
        }
    }

    protected function resetKeyThrottle(SessionInterface $session, string $key): void
    {
        $session->resetAttempts($key);
    }

    /**
     * Ne fait QUE vérifier le seuil ; n'écrit rien dans LoginLog.
     * Le code appelant doit journaliser l'issue réelle de la tentative
     * (succès, identifiants invalides, code invalide, etc.) séparément.
     */
    protected function guardIpThrottle(string $ip, int $windowMinutes, int $maxFailures): void
    {
        $failures = LoginLog::countRecentFailuresByIp($ip, $windowMinutes);

        if ($failures >= $maxFailures) {
            throw new InvalidCredentianlsException(errors: [
                'credentials' => 'Trop de tentatives depuis cette adresse. Réessayez plus tard.',
            ]);
        }
    }
}