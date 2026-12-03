<?php

declare(strict_types=1);

namespace App\Models;

use Core\Database\Model;
use Core\Security\Auth\TwoFactor\Base32;

final class UserTwoFactorAuth extends Model
{
    protected static string $table = 'user_two_factor_auth';

    public static function findByUserId(int|string $userId): ?static
    {
        return static::where('user_id', '=', $userId)->first();
    }

    public function isConfirmed(): bool
    {
        return $this->getAttribute('confirmed_at') !== null;
    }

    public function getSecret(): string
    {
        return (string) $this->getAttribute('secret');
    }

    /**
     * Génère 8 codes de récupération en clair (à afficher une seule fois à
     * l'utilisateur) et stocke leurs empreintes hachées en base.
     *
     * @return string[] Codes en clair, à afficher une seule fois.
     */
    public function generateRecoveryCodes(int $count = 8): array
    {
        $plain  = [];
        $hashed = [];

        for ($i = 0; $i < $count; $i++) {
            $code = strtolower(substr(Base32::encode(random_bytes(6)), 0, 10));
            $code = substr($code, 0, 5) . '-' . substr($code, 5, 5);

            $plain[]  = $code;
            $hashed[] = hash('sha256', $code);
        }

        $this->setAttribute('recovery_codes', json_encode($hashed));
        $this->save();

        return $plain;
    }

    /**
     * Vérifie un code de récupération et le consomme (usage unique) s'il est valide.
     */
    public function consumeRecoveryCode(string $code): bool
    {
        $stored = json_decode((string) $this->getAttribute('recovery_codes', '[]'), true) ?: [];
        $hash   = hash('sha256', trim(strtolower($code)));

        $index = array_search($hash, $stored, true);

        if ($index === false) {
            return false;
        }

        unset($stored[$index]);
        $this->setAttribute('recovery_codes', json_encode(array_values($stored)));
        $this->save();

        return true;
    }

    public function remainingRecoveryCodesCount(): int
    {
        $stored = json_decode((string) $this->getAttribute('recovery_codes', '[]'), true) ?: [];

        return count($stored);
    }
}
