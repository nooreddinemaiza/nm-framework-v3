<?php

declare(strict_types=1);

namespace Core\Security\Auth\TwoFactor;

/**
 * Encodage/décodage Base32 (RFC 4648, sans padding) — format standard
 * utilisé par les applications d'authentification (Google Authenticator...).
 */
final class Base32
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function encode(string $binary): string
    {
        if ($binary === '') {
            return '';
        }

        $bits    = '';
        foreach (str_split($binary) as $char) {
            $bits .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
        }

        $output = '';
        foreach (str_split($bits, 5) as $chunk) {
            $chunk = str_pad($chunk, 5, '0', STR_PAD_RIGHT);
            $output .= self::ALPHABET[bindec($chunk)];
        }

        return $output;
    }

    public static function decode(string $base32): string
    {
        $base32 = strtoupper((string) preg_replace('/[^A-Z2-7]/', '', $base32));

        $bits = '';
        foreach (str_split($base32) as $char) {
            $pos = strpos(self::ALPHABET, $char);
            if ($pos === false) {
                continue;
            }
            $bits .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
        }

        $binary = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) < 8) {
                break; // Reste incomplet (padding) : on ignore.
            }
            $binary .= chr(bindec($byte));
        }

        return $binary;
    }
}