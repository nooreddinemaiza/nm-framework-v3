<?php

declare(strict_types=1);

namespace Core\QrCode\Encoding;

/**
 * Jeu de caractères et table d'encodage du mode "Alphanumeric" QR
 * (ISO/IEC 18004 §7.3.4). Ce n'est PAS l'alphanumérique usuel : seules les
 * majuscules sont autorisées, et le jeu de symboles est restreint à
 * " $%*+-./:" en plus des chiffres et lettres.
 *
 * Deux caractères sont regroupés et encodés sur 11 bits (valeur = a*45+b) ;
 * un caractère isolé en fin de chaîne est encodé sur 6 bits.
 */
final class Alphanumeric
{
    public const CHARSET = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ $%*+-./:';

    /** @var array<string,int>|null */
    private static ?array $table = null;

    public static function isEncodable(string $text): bool
    {
        return $text !== '' && preg_match('/^[' . preg_quote(self::CHARSET, '/') . ']+$/', $text) === 1;
    }

    public static function valueOf(string $char): int
    {
        self::initTable();

        if (!isset(self::$table[$char])) {
            throw new \DomainException("Caractère hors du jeu alphanumérique QR : '{$char}'.");
        }

        return self::$table[$char];
    }

    private static function initTable(): void
    {
        if (self::$table !== null) {
            return;
        }

        $table = [];
        foreach (str_split(self::CHARSET) as $index => $char) {
            $table[$char] = $index;
        }

        self::$table = $table;
    }
}