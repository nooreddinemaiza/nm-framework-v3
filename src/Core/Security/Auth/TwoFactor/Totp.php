<?php

declare(strict_types=1);

namespace Core\Security\Auth\TwoFactor;

/**
 * Implémentation TOTP (RFC 6238) sur HOTP (RFC 4226), SHA-1, 6 chiffres,
 * pas de 30 secondes — le standard compatible avec Google Authenticator,
 * Authy, 1Password, etc. Aucune dépendance externe, aucun réseau requis :
 * fonctionne même si le service de mailing est indisponible.
 */
final class Totp
{
    private const DIGITS = 6;
    private const STEP   = 30;
    private const WINDOW = 1; // Tolère ±1 pas (30s avant/après) pour l'horloge du mobile.

    /**
     * Génère un secret aléatoire encodé en Base32, à stocker en base
     * (colonne `user_two_factor_auth.secret`).
     */
    public static function generateSecret(int $bytes = 20): string
    {
        return Base32::encode(random_bytes($bytes));
    }

    /**
     * URI standard `otpauth://` à encoder en QR code côté vue (via une lib JS
     * type qrcode.js, ou un service externe si vous en avez un). Aucune
     * génération d'image n'est faite ici côté serveur.
     */
    public static function provisioningUri(string $secret, string $accountLabel, string $issuer): string
    {
        $label = rawurlencode($issuer . ':' . $accountLabel);
        $query = http_build_query([
            'secret' => $secret,
            'issuer' => $issuer,
            'algorithm' => 'SHA1',
            'digits' => self::DIGITS,
            'period' => self::STEP,
        ]);

        return "otpauth://totp/{$label}?{$query}";
    }

    public static function currentCode(string $secret, ?int $timestamp = null): string
    {
        $counter = (int) floor(($timestamp ?? time()) / self::STEP);

        return self::hotp($secret, $counter);
    }

    /**
     * Vérifie un code saisi par l'utilisateur, avec tolérance de dérive d'horloge.
     */
    public static function verify(string $secret, string $code, ?int $timestamp = null): bool
    {
        $code = trim($code);

        if (!preg_match('/^\d{' . self::DIGITS . '}$/', $code)) {
            return false;
        }

        $baseCounter = (int) floor(($timestamp ?? time()) / self::STEP);

        for ($i = -self::WINDOW; $i <= self::WINDOW; $i++) {
            if (hash_equals(self::hotp($secret, $baseCounter + $i), $code)) {
                return true;
            }
        }

        return false;
    }

    private static function hotp(string $secret, int $counter): string
    {
        $binarySecret = Base32::decode($secret);
        $hash         = hash_hmac('sha1', pack('J', $counter), $binarySecret, true);

        $offset = ord($hash[strlen($hash) - 1]) & 0x0F;
        $part   = substr($hash, $offset, 4);

        $value = unpack('N', $part)[1] & 0x7FFFFFFF;
        $code  = $value % (10 ** self::DIGITS);

        return str_pad((string) $code, self::DIGITS, '0', STR_PAD_LEFT);
    }
}