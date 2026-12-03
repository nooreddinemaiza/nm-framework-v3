<?php

declare(strict_types=1);

namespace Core\QrCode\Matrix;

/**
 * Calcule le score de pénalité d'une matrice QR déjà masquée
 * (ISO/IEC 18004 §7.8.3). Le masque retenu au final est celui qui minimise
 * ce score sur les 8 candidats. Quatre règles cumulatives :
 *
 *  N1 : plages de 5+ modules consécutifs de même couleur (ligne/colonne)
 *  N2 : blocs 2x2 de modules de même couleur
 *  N3 : motifs ressemblant à un repère de coin (1:1:3:1:1) en ligne/colonne
 *  N4 : déséquilibre global entre modules sombres et clairs
 */
final class PenaltyScorer
{
    private const N1 = 3;
    private const N2 = 3;
    private const N3 = 40;
    private const N4 = 10;

    /** @param bool[][] $modules Matrice [y][x] déjà masquée. */
    public static function score(array $modules, int $size): int
    {
        $result = 0;

        // Règles N1 + N3 sur les lignes.
        for ($y = 0; $y < $size; $y++) {
            $result += self::scoreLine(
                fn (int $i) => $modules[$y][$i],
                $size
            );
        }

        // Règles N1 + N3 sur les colonnes.
        for ($x = 0; $x < $size; $x++) {
            $result += self::scoreLine(
                fn (int $i) => $modules[$i][$x],
                $size
            );
        }

        // Règle N2 : blocs 2x2 uniformes.
        for ($y = 0; $y < $size - 1; $y++) {
            for ($x = 0; $x < $size - 1; $x++) {
                if ($modules[$y][$x] === $modules[$y][$x + 1]
                    && $modules[$y][$x] === $modules[$y + 1][$x]
                    && $modules[$y][$x] === $modules[$y + 1][$x + 1]
                ) {
                    $result += self::N2;
                }
            }
        }

        // Règle N4 : équilibre sombre/clair (cible 50%, tolérance par palier de 5%).
        $dark = 0;
        foreach ($modules as $row) {
            foreach ($row as $cell) {
                if ($cell) {
                    $dark++;
                }
            }
        }
        $total = $size * $size;
        $k = intdiv(abs($dark * 20 - $total * 10) + $total - 1, $total) - 1;
        $result += max(0, $k) * self::N4;

        return $result;
    }

    /**
     * @param callable(int):bool $cellAt Accesseur de module le long d'une ligne/colonne.
     */
    private static function scoreLine(callable $cellAt, int $size): int
    {
        $result = 0;
        $runColor = false;
        $runLength = 0;
        /** @var int[] $history Historique glissant des 7 dernières longueurs de plage (pour N3). */
        $history = array_fill(0, 7, 0);

        for ($i = 0; $i < $size; $i++) {
            $cell = $cellAt($i);

            if ($cell === $runColor) {
                $runLength++;
                if ($runLength === 5) {
                    $result += self::N1;
                } elseif ($runLength > 5) {
                    $result += 1;
                }
            } else {
                self::pushHistory($history, $runLength, $size);
                if (!$runColor) {
                    $result += self::countFinderPatterns($history, $size) * self::N3;
                }
                $runColor = $cell;
                $runLength = 1;
            }
        }

        $result += self::terminateAndCount($history, $runColor, $runLength, $size) * self::N3;

        return $result;
    }

    /** @param int[] $history */
    private static function pushHistory(array &$history, int $runLength, int $size): void
    {
        if ($history[0] === 0) {
            $runLength += $size; // bordure claire virtuelle sur la toute première plage
        }
        array_pop($history);
        array_unshift($history, $runLength);
    }

    /** @param int[] $history */
    private static function terminateAndCount(array &$history, bool $currentColor, int $currentLength, int $size): int
    {
        if ($currentColor) {
            self::pushHistory($history, $currentLength, $size);
            $currentLength = 0;
        }
        $currentLength += $size; // bordure claire virtuelle en fin de ligne
        self::pushHistory($history, $currentLength, $size);

        return self::countFinderPatterns($history, $size);
    }

    /**
     * Détecte un motif clair:sombre:clair de ratio 1:1:3:1:1 dans
     * l'historique — la signature d'un faux repère de coin — et compte
     * combien des deux bordures (avant/après) confirment le motif complet
     * (0, 1 ou 2).
     *
     * @param int[] $history
     */
    private static function countFinderPatterns(array $history, int $size): int
    {
        $n = $history[1];
        $core = $n > 0
            && $history[2] === $n && $history[4] === $n && $history[5] === $n
            && $history[3] === $n * 3;

        $count = 0;
        if ($core && $history[0] >= $n * 4 && $history[6] >= $n) {
            $count++;
        }
        if ($core && $history[6] >= $n * 4 && $history[0] >= $n) {
            $count++;
        }

        return $count;
    }
}