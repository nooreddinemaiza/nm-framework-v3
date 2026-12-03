<?php

declare(strict_types=1);

namespace Core\QrCode\ErrorCorrection;

use Core\QrCode\Tables\VersionTables;

/**
 * Répartit les codewords de données en blocs (selon version + niveau EC),
 * calcule les codewords de correction Reed-Solomon pour chaque bloc, puis
 * entrelace le tout (ISO/IEC 18004 §7.6) dans l'ordre attendu par les
 * lecteurs : ceux-ci lisent codeword[0] de chaque bloc, puis codeword[1] de
 * chaque bloc, etc. — cela répartit une rafale d'erreurs localisée sur
 * plusieurs blocs au lieu de la concentrer dans un seul, qu'elle risquerait
 * de rendre irrécupérable.
 */
final class CodewordAssembler
{
    /**
     * @param int[] $dataCodewords
     * @return int[] Codewords finaux (données + EC), prêts à être placés
     *               dans la matrice via le scan en zigzag.
     */
    public static function assemble(array $dataCodewords, int $version, EccLevel $level): array
    {
        $numBlocks = VersionTables::numErrorCorrectionBlocks($version, $level);
        $eccPerBlock = VersionTables::eccCodewordsPerBlock($version, $level);
        $totalRawCodewords = intdiv(VersionTables::numRawDataModules($version), 8);

        $numShortBlocks = $numBlocks - ($totalRawCodewords % $numBlocks);
        $shortBlockLength = intdiv($totalRawCodewords, $numBlocks);

        $blocks = [];
        $offset = 0;

        for ($i = 0; $i < $numBlocks; $i++) {
            $blockDataLength = $shortBlockLength - $eccPerBlock + ($i < $numShortBlocks ? 0 : 1);
            $blockData = array_slice($dataCodewords, $offset, $blockDataLength);
            $offset += $blockDataLength;

            $ecc = ReedSolomon::encode($blockData, $eccPerBlock);

            if ($i < $numShortBlocks) {
                // Les blocs courts reçoivent un octet de bourrage virtuel (0) qui
                // sera sauté à l'entrelacement — nécessaire pour garder tous les
                // blocs alignés sur la même longueur lors de la lecture colonne par colonne.
                $blockData[] = 0;
            }

            $blocks[] = array_merge($blockData, $ecc);
        }

        $longestBlockLength = $shortBlockLength - $eccPerBlock + 1 + $eccPerBlock; // = shortBlockLength + 1

        $result = [];
        for ($col = 0; $col < $longestBlockLength; $col++) {
            foreach ($blocks as $blockIndex => $block) {
                $isPaddingSlot = $col === ($shortBlockLength - $eccPerBlock) && $blockIndex < $numShortBlocks;
                if (!$isPaddingSlot) {
                    $result[] = $block[$col];
                }
            }
        }

        return $result;
    }
}