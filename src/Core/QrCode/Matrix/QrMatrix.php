<?php

declare(strict_types=1);

namespace Core\QrCode\Matrix;

use Core\QrCode\ErrorCorrection\EccLevel;
use Core\QrCode\Tables\VersionTables;

/**
 * Construit la grille finale de modules (pixels) d'un QR code à partir des
 * codewords finaux (données + correction d'erreur déjà entrelacées) :
 * dessine les motifs de fonction (repères, timing, alignements, info de
 * format/version), place les codewords en zigzag, teste les 8 masques et
 * conserve celui de score de pénalité minimal (ISO/IEC 18004 §7 et §8.4).
 *
 * Une fois construite, l'instance est immuable : consultez-la via isDark().
 */
final class QrMatrix
{
    public readonly int $size;

    /** @var bool[][] Grille [y][x] ; true = module sombre. */
    private array $modules;

    /** @var bool[][] Marque les modules de fonction (non affectés par le masquage). */
    private array $isFunction;

    public readonly int $maskUsed;

    /**
     * @param int[] $finalCodewords Codewords entrelacés (données + EC), voir CodewordAssembler.
     */
    public function __construct(
        public readonly int $version,
        public readonly EccLevel $eccLevel,
        array $finalCodewords,
        int $forcedMask = -1,
    ) {
        VersionTables::assertValidVersion($version);
        if ($forcedMask !== -1 && ($forcedMask < 0 || $forcedMask > 7)) {
            throw new \InvalidArgumentException("Masque forcé invalide : {$forcedMask} (attendu -1 ou 0-7).");
        }

        $this->size = VersionTables::moduleSize($version);
        $this->modules = array_fill(0, $this->size, array_fill(0, $this->size, false));
        $this->isFunction = array_fill(0, $this->size, array_fill(0, $this->size, false));

        $this->drawFunctionPatterns();
        $this->drawCodewords($finalCodewords);
        $this->maskUsed = $forcedMask === -1
            ? $this->chooseBestMask()
            : $this->applyChosenMask($forcedMask);
    }

    public function isDark(int $x, int $y): bool
    {
        if ($x < 0 || $x >= $this->size || $y < 0 || $y >= $this->size) {
            return false;
        }

        return $this->modules[$y][$x];
    }

    /** @return bool[][] */
    public function toArray(): array
    {
        return $this->modules;
    }

    // ---- Motifs de fonction ----------------------------------------------

    private function drawFunctionPatterns(): void
    {
        for ($i = 0; $i < $this->size; $i++) {
            $this->setFunctionModule(6, $i, $i % 2 === 0);
            $this->setFunctionModule($i, 6, $i % 2 === 0);
        }

        $this->drawFinderPattern(3, 3);
        $this->drawFinderPattern($this->size - 4, 3);
        $this->drawFinderPattern(3, $this->size - 4);

        $positions = VersionTables::alignmentPatternPositions($this->version);
        $numAlign = count($positions);
        $skip = [[0, 0], [0, $numAlign - 1], [$numAlign - 1, 0]];

        for ($i = 0; $i < $numAlign; $i++) {
            for ($j = 0; $j < $numAlign; $j++) {
                if (in_array([$i, $j], $skip, true)) {
                    continue; // chevaucherait un repère de coin
                }
                $this->drawAlignmentPattern($positions[$i], $positions[$j]);
            }
        }

        $this->drawFormatBits(0); // valeur factice, réécrite après le choix du masque
        $this->drawVersionBits();
    }

    private function drawFinderPattern(int $cx, int $cy): void
    {
        for ($dy = -4; $dy <= 4; $dy++) {
            for ($dx = -4; $dx <= 4; $dx++) {
                $x = $cx + $dx;
                $y = $cy + $dy;
                if ($x >= 0 && $x < $this->size && $y >= 0 && $y < $this->size) {
                    $ring = max(abs($dx), abs($dy));
                    $this->setFunctionModule($x, $y, $ring !== 2 && $ring !== 4);
                }
            }
        }
    }

    private function drawAlignmentPattern(int $cx, int $cy): void
    {
        for ($dy = -2; $dy <= 2; $dy++) {
            for ($dx = -2; $dx <= 2; $dx++) {
                $ring = max(abs($dx), abs($dy));
                $this->setFunctionModule($cx + $dx, $cy + $dy, $ring !== 1);
            }
        }
    }

    private function drawFormatBits(int $mask): void
    {
        $bits = MaskPattern::formatBits($this->eccLevel->formatBits(), $mask);
        $bit = fn (int $i): bool => (($bits >> $i) & 1) === 1;

        for ($i = 0; $i <= 5; $i++) {
            $this->setFunctionModule(8, $i, $bit($i));
        }
        $this->setFunctionModule(8, 7, $bit(6));
        $this->setFunctionModule(8, 8, $bit(7));
        $this->setFunctionModule(7, 8, $bit(8));
        for ($i = 9; $i <= 14; $i++) {
            $this->setFunctionModule(14 - $i, 8, $bit($i));
        }

        for ($i = 0; $i <= 7; $i++) {
            $this->setFunctionModule($this->size - 1 - $i, 8, $bit($i));
        }
        for ($i = 8; $i <= 14; $i++) {
            $this->setFunctionModule(8, $this->size - 15 + $i, $bit($i));
        }
        $this->setFunctionModule(8, $this->size - 8, true); // module toujours sombre
    }

    private function drawVersionBits(): void
    {
        if ($this->version < 7) {
            return;
        }

        $bits = MaskPattern::versionBits($this->version);
        $bit = fn (int $i): bool => (($bits >> $i) & 1) === 1;

        for ($i = 0; $i < 18; $i++) {
            $a = $this->size - 11 + ($i % 3);
            $b = intdiv($i, 3);
            $this->setFunctionModule($a, $b, $bit($i));
            $this->setFunctionModule($b, $a, $bit($i));
        }
    }

    private function setFunctionModule(int $x, int $y, bool $dark): void
    {
        $this->modules[$y][$x] = $dark;
        $this->isFunction[$y][$x] = true;
    }

    // ---- Placement des codewords et masquage ------------------------------

    /** @param int[] $codewords */
    private function drawCodewords(array $codewords): void
    {
        $bitIndex = 0;
        $totalBits = count($codewords) * 8;

        // IMPORTANT : $rightBase est l'itérateur de boucle et ne doit jamais
        // être modifié dans le corps — seul $right (dérivé) saute la colonne
        // du motif de timing (x=6). Réutiliser $rightBase comme variable de
        // travail décale silencieusement toutes les paires de colonnes
        // suivantes d'une position, ce qui corrompt le placement des bits
        // sans provoquer d'erreur PHP (bug détecté et corrigé après tests
        // de décodage réels sur toutes les versions/niveaux EC).
        for ($rightBase = $this->size - 1; $rightBase > 0; $rightBase -= 2) {
            $right = $rightBase <= 6 ? $rightBase - 1 : $rightBase;

            for ($vert = 0; $vert < $this->size; $vert++) {
                for ($j = 0; $j < 2; $j++) {
                    $x = $right - $j;
                    $upward = (($right + 1) & 2) === 0;
                    $y = $upward ? ($this->size - 1 - $vert) : $vert;

                    if (!$this->isFunction[$y][$x] && $bitIndex < $totalBits) {
                        $byte = $codewords[$bitIndex >> 3];
                        $bit = (($byte >> (7 - ($bitIndex & 7))) & 1) === 1;
                        $this->modules[$y][$x] = $bit;
                        $bitIndex++;
                    }
                    // Les éventuels bits de bourrage restants (0 à 7) restent clairs.
                }
            }
        }
    }

    private function toggleMask(int $mask): void
    {
        for ($y = 0; $y < $this->size; $y++) {
            for ($x = 0; $x < $this->size; $x++) {
                if (!$this->isFunction[$y][$x] && MaskPattern::apply($mask, $x, $y)) {
                    $this->modules[$y][$x] = !$this->modules[$y][$x];
                }
            }
        }
    }

    private function chooseBestMask(): int
    {
        $bestMask = 0;
        $bestScore = PHP_INT_MAX;

        for ($mask = 0; $mask <= 7; $mask++) {
            $this->toggleMask($mask);
            $this->drawFormatBits($mask);
            $score = PenaltyScorer::score($this->modules, $this->size);
            if ($score < $bestScore) {
                $bestScore = $score;
                $bestMask = $mask;
            }
            $this->toggleMask($mask); // annule le masque (XOR involutif)
        }

        $this->toggleMask($bestMask);
        $this->drawFormatBits($bestMask);

        return $bestMask;
    }

    private function applyChosenMask(int $mask): int
    {
        $this->toggleMask($mask);
        $this->drawFormatBits($mask);

        return $mask;
    }
}