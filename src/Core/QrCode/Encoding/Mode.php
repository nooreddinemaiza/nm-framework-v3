<?php

declare(strict_types=1);

namespace Core\QrCode\Encoding;

/**
 * Mode d'encodage d'un segment de données (ISO/IEC 18004 §7.3).
 * Choisir le mode le plus restrictif possible pour un texte donné réduit
 * le nombre de bits nécessaires, donc potentiellement la version (taille)
 * du QR code : Numeric > Alphanumeric > Byte, du plus compact au plus
 * permissif.
 *
 * Le mode Kanji n'est pas implémenté (peu pertinent hors marché japonais et
 * nécessite l'encodage Shift-JIS) ; tout ce qui n'est ni numérique ni
 * alphanumérique QR bascule automatiquement en mode Byte (UTF-8).
 */
enum Mode: int
{
    case NUMERIC      = 0b0001;
    case ALPHANUMERIC = 0b0010;
    case BYTE         = 0b0100;

    /**
     * Largeur (en bits) du champ "nombre de caractères" pour ce mode, qui
     * varie selon la plage de version du QR code (ISO/IEC 18004 Table 3).
     */
    public function charCountBits(int $version): int
    {
        $tier = match (true) {
            $version <= 9  => 0,
            $version <= 26 => 1,
            default        => 2, // versions 27-40
        };

        return match ($this) {
            self::NUMERIC      => [10, 12, 14][$tier],
            self::ALPHANUMERIC => [9, 11, 13][$tier],
            self::BYTE         => [8, 16, 16][$tier],
        };
    }

    /**
     * Détecte automatiquement le mode le plus compact capable de représenter
     * intégralement la chaîne donnée.
     */
    public static function detect(string $text): self
    {
        if ($text !== '' && preg_match('/^[0-9]+$/', $text) === 1) {
            return self::NUMERIC;
        }

        if ($text !== '' && preg_match('/^[' . preg_quote(Alphanumeric::CHARSET, '/') . ']+$/', $text) === 1) {
            return self::ALPHANUMERIC;
        }

        return self::BYTE;
    }
}