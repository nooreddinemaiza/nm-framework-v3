<?php

declare(strict_types=1);

namespace Core\QrCode\ErrorCorrection;

/**
 * Encodeur Reed-Solomon sur GF(256), tel que défini par la norme QR
 * (ISO/IEC 18004 §7.5). Calcule les codewords de correction d'erreur à
 * partir des codewords de données, par division polynomiale dans le corps
 * de Galois.
 *
 * Le générateur de polynôme est mis en cache par nombre de codewords EC
 * (les mêmes valeurs reviennent pour beaucoup de blocs/versions).
 */
final class ReedSolomon
{
    /** @var array<int, int[]> */
    private static array $generatorCache = [];

    /**
     * @param int[] $dataCodewords Octets de données (0-255) du bloc.
     * @param int   $ecCount       Nombre de codewords de correction à produire.
     * @return int[] Codewords de correction d'erreur (longueur = $ecCount).
     */
    public static function encode(array $dataCodewords, int $ecCount): array
    {
        if ($ecCount <= 0) {
            return [];
        }

        $generator = self::generatorPolynomial($ecCount);

        // Polynôme du message = données suivies de $ecCount zéros (division polynomiale).
        $remainder = $dataCodewords;
        $remainder = array_pad($remainder, count($dataCodewords) + $ecCount, 0);

        $dataLen = count($dataCodewords);
        for ($i = 0; $i < $dataLen; $i++) {
            $coefficient = $remainder[$i];
            if ($coefficient === 0) {
                continue;
            }

            for ($j = 0; $j < count($generator); $j++) {
                $remainder[$i + $j] ^= GaloisField::multiply($generator[$j], $coefficient);
            }
        }

        return array_slice($remainder, $dataLen, $ecCount);
    }

    /**
     * Construit le polynôme générateur : produit de (x - a^i) pour i = 0..ecCount-1
     * dans GF(256), sous forme de tableau de coefficients (degré décroissant).
     *
     * @return int[]
     */
    private static function generatorPolynomial(int $ecCount): array
    {
        if (isset(self::$generatorCache[$ecCount])) {
            return self::$generatorCache[$ecCount];
        }

        $poly = [1];

        for ($i = 0; $i < $ecCount; $i++) {
            $poly = self::multiplyPolynomials($poly, [1, GaloisField::exp($i)]);
        }

        self::$generatorCache[$ecCount] = $poly;

        return $poly;
    }

    /**
     * Multiplie deux polynômes (tableaux de coefficients, degré décroissant)
     * dans GF(256).
     *
     * @param int[] $p
     * @param int[] $q
     * @return int[]
     */
    private static function multiplyPolynomials(array $p, array $q): array
    {
        $result = array_fill(0, count($p) + count($q) - 1, 0);

        foreach ($p as $i => $pCoef) {
            if ($pCoef === 0) {
                continue;
            }
            foreach ($q as $j => $qCoef) {
                if ($qCoef === 0) {
                    continue;
                }
                $result[$i + $j] ^= GaloisField::multiply($pCoef, $qCoef);
            }
        }

        return $result;
    }
}