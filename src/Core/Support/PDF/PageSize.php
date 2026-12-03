<?php
declare(strict_types=1);

namespace Core\Support\PDF;

use Core\Support\PDF\Exception\PdfException;

final class PageSize
{
    public const A3 = [841.89, 1190.55];
    public const A4 = [595.28, 841.89];
    public const A5 = [419.53, 595.28];
    public const LETTER = [612.0, 792.0];
    public const LEGAL = [612.0, 1008.0];

    /** @param array{0:float|int,1:float|int} $size @return array{0:float,1:float} en points */
    public static function resolve(array $size, bool $landscape = false): array
    {
        if (count($size) !== 2) {
            throw new PdfException('Format de page invalide.');
        }
        [$w, $h] = [(float) $size[0], (float) $size[1]];
        foreach ([$w, $h] as $v) {
            if (!is_finite($v) || $v < 36 || $v > 14_400) {
                throw new PdfException('Dimension de page hors limites (36–14400 pt).');
            }
        }
        return $landscape ? [max($w, $h), min($w, $h)] : [$w, $h];
    }
}
