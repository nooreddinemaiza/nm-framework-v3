<?php

declare(strict_types=1);

namespace Core\QrCode\Renderer;

use Core\QrCode\Matrix\QrMatrix;

/**
 * Rendu texte pour le terminal (debug, scripts CLI, ex : afficher un
 * code TOTP de secours dans les logs d'un environnement de dev). Utilise
 * des demi-blocs Unicode pour tenir sur deux modules par ligne de texte,
 * ce qui donne un rendu à peu près carré dans la plupart des terminaux.
 */
final class AsciiRenderer implements RendererInterface
{
    public function render(QrMatrix $matrix, RenderOptions $options): string
    {
        $size = $matrix->size;
        $margin = $options->margin;
        $total = $size + $margin * 2;

        $isDark = function (int $x, int $y) use ($matrix, $margin, $total): bool {
            if ($x < 0 || $x >= $total || $y < 0 || $y >= $total) {
                return false;
            }

            return $matrix->isDark($x - $margin, $y - $margin);
        };

        $lines = [];
        for ($y = 0; $y < $total; $y += 2) {
            $line = '';
            for ($x = 0; $x < $total; $x++) {
                $top = $isDark($x, $y);
                $bottom = $isDark($x, $y + 1);
                $line .= match (true) {
                    $top && $bottom   => '█',
                    $top && !$bottom  => '▀',
                    !$top && $bottom  => '▄',
                    default           => ' ',
                };
            }
            $lines[] = $line;
        }

        return implode("\n", $lines) . "\n";
    }
}