<?php

declare(strict_types=1);

namespace Core\Security;

/**
 * Formats disponibles pour la génération de codes de validation.
 */
enum ValidationCodeFormat: string
{
    case NUMERIC              = 'numeric';              // 0-9
    case ALPHA                = 'alpha';                // a-z
    case ALPHA_UPPER          = 'alpha_upper';           // A-Z
    case ALPHA_MIXED          = 'alpha_mixed';           // a-zA-Z
    case ALPHANUMERIC         = 'alphanumeric';          // a-z0-9
    case ALPHANUMERIC_UPPER   = 'alphanumeric_upper';    // A-Z0-9
    case ALPHANUMERIC_MIXED   = 'alphanumeric_mixed';    // a-zA-Z0-9
    case ALPHANUMERIC_SAFE    = 'alphanumeric_safe';     // sans caractères ambigus (0/O, 1/l/I...)
    case HEX                  = 'hex';                   // 0-9a-f

    public function charset(): string
    {
        return match ($this) {
            self::NUMERIC            => '0123456789',
            self::ALPHA               => 'abcdefghijklmnopqrstuvwxyz',
            self::ALPHA_UPPER         => 'ABCDEFGHIJKLMNOPQRSTUVWXYZ',
            self::ALPHA_MIXED         => 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ',
            self::ALPHANUMERIC        => 'abcdefghijklmnopqrstuvwxyz0123456789',
            self::ALPHANUMERIC_UPPER  => 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789',
            self::ALPHANUMERIC_MIXED  => 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789',
            // Exclut 0/O, 1/I/l pour éviter les confusions visuelles (codes lus à l'oral, SMS...)
            self::ALPHANUMERIC_SAFE   => 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789',
            self::HEX                 => '0123456789abcdef',
        };
    }
}