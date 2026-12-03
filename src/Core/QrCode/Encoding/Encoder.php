<?php

declare(strict_types=1);

namespace Core\QrCode\Encoding;

use Core\QrCode\ErrorCorrection\EccLevel;
use Core\QrCode\Exception\QrCodeException;
use Core\QrCode\Tables\VersionTables;

/**
 * Sélectionne la plus petite version de QR code capable de contenir le
 * segment donné au niveau de correction demandé, puis construit le flux de
 * codewords de données complet : indicateur de mode, compteur de
 * caractères, données, terminateur, alignement sur l'octet, et bourrage.
 */
final class Encoder
{
    /**
     * @return array{version:int, level:EccLevel, codewords:int[]}
     */
    public static function encode(
        Segment $segment,
        EccLevel $minLevel,
        int $minVersion = 1,
        int $maxVersion = 40,
        bool $boostEccLevel = true,
    ): array {
        VersionTables::assertValidVersion($minVersion);
        VersionTables::assertValidVersion($maxVersion);

        if ($segment->numChars === 0) {
            throw QrCodeException::emptyData();
        }

        $version = self::findSmallestVersion($segment, $minLevel, $minVersion, $maxVersion);
        $level = $boostEccLevel
            ? self::boostEccLevel($segment, $version, $minLevel)
            : $minLevel;

        $capacityBits = VersionTables::numDataCodewords($version, $level) * 8;

        $buffer = new BitBuffer();
        $segment->writeTo($buffer, $version);

        // Terminateur : jusqu'à 4 bits à zéro (moins si la capacité est presque atteinte).
        $buffer->appendBits(0, min(4, max(0, $capacityBits - $buffer->length())));
        $buffer->padToByteBoundary();
        $buffer->fillWithPaddingBytes($capacityBits);

        return [
            'version'   => $version,
            'level'     => $level,
            'codewords' => $buffer->toCodewords(),
        ];
    }

    private static function findSmallestVersion(Segment $segment, EccLevel $level, int $minVersion, int $maxVersion): int
    {
        for ($version = $minVersion; $version <= $maxVersion; $version++) {
            $capacityBits = VersionTables::numDataCodewords($version, $level) * 8;
            if ($segment->totalBits($version) <= $capacityBits) {
                return $version;
            }
        }

        $maxCapacity = VersionTables::numDataCodewords($maxVersion, $level) * 8;
        throw QrCodeException::dataTooLong($segment->totalBits($maxVersion), $maxCapacity, $level->value);
    }

    /**
     * Une fois la version fixée, monte gratuitement le niveau de correction
     * d'erreur tant que les données tiennent toujours dans la même version
     * (plus de robustesse sans coût de taille additionnel).
     */
    private static function boostEccLevel(Segment $segment, int $version, EccLevel $level): EccLevel
    {
        // Ordre croissant de robustesse : L < M < Q < H.
        $ordered = [EccLevel::L, EccLevel::M, EccLevel::Q, EccLevel::H];
        $best = $level;
        $dataBits = $segment->totalBits($version);

        foreach ($ordered as $candidate) {
            if (self::rank($candidate) <= self::rank($best)) {
                continue; // ne jamais redescendre
            }
            $capacityBits = VersionTables::numDataCodewords($version, $candidate) * 8;
            if ($dataBits <= $capacityBits) {
                $best = $candidate;
            }
        }

        return $best;
    }

    private static function rank(EccLevel $level): int
    {
        return match ($level) {
            EccLevel::L => 0,
            EccLevel::M => 1,
            EccLevel::Q => 2,
            EccLevel::H => 3,
        };
    }
}