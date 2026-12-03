<?php

declare(strict_types=1);

namespace Core\QrCode\Matrix;

/**
 * Les 8 motifs de masquage standard (ISO/IEC 18004 §7.8.2). Le masquage
 * XORe certains modules de données pour éviter les zones qui gênent la
 * lecture optique (grandes plages uniformes, motifs ressemblant à un
 * repère de coin...). Le "meilleur" masque pour un contenu donné est
 * choisi par score de pénalité (voir PenaltyScorer), pas fixé à l'avance.
 */
final class MaskPattern
{
    /**
     * Retourne true si le module (x, y) doit être inversé pour le masque
     * donné (0 à 7).
     */
    public static function apply(int $mask, int $x, int $y): bool
    {
        return match ($mask) {
            0 => ($x + $y) % 2 === 0,
            1 => $y % 2 === 0,
            2 => $x % 3 === 0,
            3 => ($x + $y) % 3 === 0,
            4 => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0,
            5 => ($x * $y) % 2 + ($x * $y) % 3 === 0,
            6 => (($x * $y) % 2 + ($x * $y) % 3) % 2 === 0,
            7 => ((($x + $y) % 2) + ($x * $y) % 3) % 2 === 0,
            default => throw new \InvalidArgumentException("Masque invalide : {$mask} (attendu 0-7)."),
        };
    }

    /**
     * Bits d'information de format (5 bits utiles : 2 bits de niveau EC +
     * 3 bits de masque) complétés par 10 bits de correction BCH(15,5), puis
     * XORés avec le masque fixe 0b101010000010010 imposé par la norme pour
     * qu'aucune combinaison ne produise une séquence entièrement blanche.
     */
    public static function formatBits(int $eccFormatBits, int $mask): int
    {
        $data = ($eccFormatBits << 3) | $mask;
        $remainder = $data;

        for ($i = 0; $i < 10; $i++) {
            $remainder = ($remainder << 1) ^ ((($remainder >> 9) & 1) * 0x537);
        }

        return (($data << 10) | $remainder) ^ 0x5412;
    }

    /**
     * Bits d'information de version (versions 7 à 40 uniquement) : 6 bits
     * de numéro de version complétés par 12 bits de correction BCH(18,6).
     */
    public static function versionBits(int $version): int
    {
        $remainder = $version;

        for ($i = 0; $i < 12; $i++) {
            $remainder = ($remainder << 1) ^ ((($remainder >> 11) & 1) * 0x1F25);
        }

        return ($version << 12) | $remainder;
    }
}