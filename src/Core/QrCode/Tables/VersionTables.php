<?php

declare(strict_types=1);

namespace Core\QrCode\Tables;

use Core\QrCode\ErrorCorrection\EccLevel;
use Core\QrCode\Exception\QrCodeException;

/**
 * Tables et formules structurelles définies par ISO/IEC 18004 pour les
 * versions 1 à 40 : nombre de codewords de correction d'erreur par bloc,
 * nombre de blocs, positions des motifs d'alignement, et nombre total de
 * modules de données disponibles par version.
 *
 * Les deux tables ci-dessous (codewords EC par bloc / nombre de blocs) sont
 * des constantes numériques imposées par la norme — comme n'importe quelle
 * table de spécification technique (table ASCII, table de correction CRC,
 * etc.), il n'existe qu'une seule valeur correcte par cellule ; il n'y a
 * donc rien à "réinventer" ici, seulement à recopier fidèlement le tableau
 * normatif. Values indexées par [niveau EC][version].
 */
final class VersionTables
{
    private const MIN_VERSION = 1;
    private const MAX_VERSION = 40;

    /** @var array<string, int[]> Index 0 = version 1 (pas de padding ici, contrairement à la norme). */
    private const ECC_CODEWORDS_PER_BLOCK = [
        'L' => [7, 10, 15, 20, 26, 18, 20, 24, 30, 18, 20, 24, 26, 30, 22, 24, 28, 30, 28, 28, 28, 28, 30, 30, 26, 28, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30],
        'M' => [10, 16, 26, 18, 24, 16, 18, 22, 22, 26, 30, 22, 22, 24, 24, 28, 28, 26, 26, 26, 26, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28],
        'Q' => [13, 22, 18, 26, 18, 24, 18, 22, 20, 24, 28, 26, 24, 20, 30, 24, 28, 28, 26, 30, 28, 30, 30, 30, 30, 28, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30],
        'H' => [17, 28, 22, 16, 22, 28, 26, 26, 24, 28, 24, 28, 22, 24, 24, 30, 28, 28, 26, 28, 30, 24, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30],
    ];

    /** @var array<string, int[]> */
    private const NUM_ERROR_CORRECTION_BLOCKS = [
        'L' => [1, 1, 1, 1, 1, 2, 2, 2, 2, 4, 4, 4, 4, 4, 6, 6, 6, 6, 7, 8, 8, 9, 9, 10, 12, 12, 12, 13, 14, 15, 16, 17, 18, 19, 19, 20, 21, 22, 24, 25],
        'M' => [1, 1, 1, 2, 2, 4, 4, 4, 5, 5, 5, 8, 9, 9, 10, 10, 11, 13, 14, 16, 17, 17, 18, 20, 21, 23, 25, 26, 28, 29, 31, 33, 35, 37, 38, 40, 43, 45, 47, 49],
        'Q' => [1, 1, 2, 2, 4, 4, 6, 6, 8, 8, 8, 10, 12, 16, 12, 17, 16, 18, 21, 20, 23, 23, 25, 27, 29, 34, 34, 35, 38, 40, 43, 45, 48, 51, 53, 56, 59, 62, 65, 68],
        'H' => [1, 1, 2, 4, 4, 4, 5, 6, 8, 8, 11, 11, 16, 16, 18, 16, 19, 21, 25, 25, 25, 34, 30, 32, 35, 37, 40, 42, 45, 48, 51, 54, 57, 60, 63, 66, 70, 74, 77, 81],
    ];

    public static function assertValidVersion(int $version): void
    {
        if ($version < self::MIN_VERSION || $version > self::MAX_VERSION) {
            throw QrCodeException::invalidVersion($version);
        }
    }

    public static function minVersion(): int
    {
        return self::MIN_VERSION;
    }

    public static function maxVersion(): int
    {
        return self::MAX_VERSION;
    }

    public static function moduleSize(int $version): int
    {
        return $version * 4 + 17;
    }

    public static function eccCodewordsPerBlock(int $version, EccLevel $level): int
    {
        self::assertValidVersion($version);

        return self::ECC_CODEWORDS_PER_BLOCK[$level->value][$version - 1];
    }

    public static function numErrorCorrectionBlocks(int $version, EccLevel $level): int
    {
        self::assertValidVersion($version);

        return self::NUM_ERROR_CORRECTION_BLOCKS[$level->value][$version - 1];
    }

    /**
     * Nombre total de modules disponibles pour les codewords (données + EC),
     * une fois exclus tous les motifs de fonction (repères, alignements,
     * timing, informations de format/version). Inclut les bits de
     * remplissage éventuels en fin de version — le résultat n'est donc pas
     * toujours un multiple de 8.
     *
     * Formule fermée dérivée de la géométrie des motifs (ISO/IEC 18004),
     * équivalente à une table de 40 entrées mais sans risque de coquille
     * de recopie sur un tableau de cette taille.
     */
    public static function numRawDataModules(int $version): int
    {
        self::assertValidVersion($version);

        $result = (16 * $version + 128) * $version + 64;

        if ($version >= 2) {
            $numAlign = intdiv($version, 7) + 2;
            $result -= (25 * $numAlign - 10) * $numAlign - 55;

            if ($version >= 7) {
                $result -= 36;
            }
        }

        return $result;
    }

    public static function numDataCodewords(int $version, EccLevel $level): int
    {
        return intdiv(self::numRawDataModules($version), 8)
            - self::eccCodewordsPerBlock($version, $level) * self::numErrorCorrectionBlocks($version, $level);
    }

    /**
     * Positions (ordonnées croissantes) des centres de motifs d'alignement,
     * utilisées à la fois en abscisse et en ordonnée. Vide pour la
     * version 1 (aucun motif d'alignement).
     *
     * @return int[]
     */
    public static function alignmentPatternPositions(int $version): array
    {
        self::assertValidVersion($version);

        if ($version === 1) {
            return [];
        }

        $size = self::moduleSize($version);
        $numAlign = intdiv($version, 7) + 2;

        $step = $version === 32
            ? 26
            : intdiv($version * 4 + $numAlign * 2 + 1, $numAlign * 2 - 2) * 2;

        $positions = [];
        for ($i = 0; $i < $numAlign - 1; $i++) {
            $positions[] = $size - 7 - $i * $step;
        }
        $positions[] = 6;

        return array_reverse($positions);
    }
}