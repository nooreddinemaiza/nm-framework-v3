<?php
declare(strict_types=1);

namespace Core\Support\PDF\Layout;

use Core\Support\PDF\Exception\PdfException;
use Core\Support\PDF\Font\FontInterface;

/** Retour à la ligne, indépendant du rendu. Travaille sur du texte déjà encodé. */
final class TextWrapper
{
    /** @return string[] lignes encodées */
    public static function wrap(FontInterface $font, string $encoded, float $size, float $maxWidth): array
    {
        if ($maxWidth <= 0 || $size <= 0) {
            throw new PdfException('Largeur ou taille de texte invalide.');
        }
        $k = $size / 1000;
        $space = $font->width(' ') * $k;
        $lines = [];
        foreach (explode("\n", $encoded) as $para) {
            $cur = '';
            $curW = 0.0;
            foreach (explode(' ', $para) as $word) {
                $wordW = $font->width($word) * $k;
                $candidate = $cur === '' ? $wordW : $curW + $space + $wordW;
                if ($candidate <= $maxWidth) {
                    $cur = $cur === '' ? $word : $cur . ' ' . $word;
                    $curW = $candidate;
                    continue;
                }
                if ($cur !== '') {
                    $lines[] = $cur;
                }
                // mot plus large que la ligne : coupe caractère par caractère (progression garantie)
                while (strlen($word) > 1 && $font->width($word) * $k > $maxWidth) {
                    $n = 1;
                    while ($n < strlen($word) && $font->width(substr($word, 0, $n + 1)) * $k <= $maxWidth) {
                        $n++;
                    }
                    $lines[] = substr($word, 0, $n);
                    $word = substr($word, $n);
                }
                $cur = $word;
                $curW = $font->width($word) * $k;
            }
            $lines[] = $cur;
        }
        return $lines;
    }
}
