<?php

declare(strict_types=1);

namespace Core\QrCode\ErrorCorrection;

/**
 * Arithmétique dans le corps de Galois GF(2^8), polynôme réducteur
 * x^8 + x^4 + x^3 + x^2 + 1 (0x11D) — celui imposé par la norme QR
 * (ISO/IEC 18004) pour le calcul Reed-Solomon.
 *
 * Les tables exp/log sont précalculées une seule fois (static) et
 * réutilisées par toutes les instances de ReedSolomon, ce qui rend les
 * multiplications/divisions en O(1) au lieu de recalculer le polynôme à
 * chaque appel.
 */
final class GaloisField
{
    private const PRIME_POLY = 0x11D;
    private const FIELD_SIZE = 256;

    /** @var int[]|null */
    private static ?array $expTable = null;

    /** @var int[]|null */
    private static ?array $logTable = null;

    public static function exp(int $power): int
    {
        self::initTables();
        $power = $power % 255;
        if ($power < 0) {
            $power += 255;
        }

        return self::$expTable[$power];
    }

    public static function log(int $value): int
    {
        self::initTables();

        if ($value === 0) {
            throw new \DomainException('log(0) est indéfini dans GF(256).');
        }

        return self::$logTable[$value];
    }

    public static function multiply(int $a, int $b): int
    {
        if ($a === 0 || $b === 0) {
            return 0;
        }

        return self::exp(self::log($a) + self::log($b));
    }

    public static function divide(int $a, int $b): int
    {
        if ($b === 0) {
            throw new \DomainException('Division par zéro dans GF(256).');
        }
        if ($a === 0) {
            return 0;
        }

        return self::exp(self::log($a) - self::log($b));
    }

    public static function inverse(int $a): int
    {
        if ($a === 0) {
            throw new \DomainException("L'inverse de 0 est indéfini dans GF(256).");
        }

        return self::exp(255 - self::log($a));
    }

    private static function initTables(): void
    {
        if (self::$expTable !== null) {
            return;
        }

        $exp = array_fill(0, 512, 0); // marge x2 pour éviter le modulo dans les boucles chaudes
        $log = array_fill(0, self::FIELD_SIZE, 0);

        $x = 1;
        for ($i = 0; $i < 255; $i++) {
            $exp[$i] = $x;
            $log[$x] = $i;

            $x <<= 1;
            if ($x & 0x100) {
                $x ^= self::PRIME_POLY;
            }
        }

        for ($i = 255; $i < 512; $i++) {
            $exp[$i] = $exp[$i - 255];
        }

        self::$expTable = $exp;
        self::$logTable = $log;
    }
}