<?php

declare(strict_types=1);

namespace Core\Security\Auth\TwoFactor;

use App\Models\UserTwoFactorAuth;

/**
 * Vérifie un code 2FA (TOTP, avec repli sur un code de récupération) pour un
 * utilisateur donné. Centralise l'accès à UserTwoFactorAuth afin d'être
 * réutilisable aussi bien pendant le login (TwoFactorAuthenticator) que pour
 * une vérification 2FA hors login (action sensible, paramètres du compte...).
 *
 * Ne gère volontairement pas la confirmation initiale d'un secret TOTP
 * (setup) : à ce stade le secret vit en session, pas encore en base — voir
 * TwoFactorSetupController::confirm().
 */
final class TotpVerificationService
{
    /**
     * Vérifie un code TOTP saisi. Si le code ne correspond pas au TOTP
     * courant, tente un code de récupération à usage unique en repli.
     */
    public function verify(int|string $userId, string $code): bool
    {
        $record = $this->confirmedRecordFor($userId);
        if ($record === null) {
            return false;
        }

        if (Totp::verify($record->getSecret(), $code)) {
            return true;
        }

        return $record->consumeRecoveryCode($code);
    }

    /**
     * Vérifie uniquement le code TOTP, sans repli sur les codes de
     * récupération. Utile quand un code de récupération n'a pas de sens
     * dans le contexte (ex: reconfirmation immédiate après un setup).
     */
    public function verifyTotpOnly(int|string $userId, string $code): bool
    {
        $record = $this->confirmedRecordFor($userId);

        return $record !== null && Totp::verify($record->getSecret(), $code);
    }

    public function hasConfirmedTotp(int|string $userId): bool
    {
        return $this->confirmedRecordFor($userId) !== null;
    }

    private function confirmedRecordFor(int|string $userId): ?UserTwoFactorAuth
    {
        $record = UserTwoFactorAuth::findByUserId($userId);

        return ($record !== null && $record->isConfirmed()) ? $record : null;
    }
}