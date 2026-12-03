<?php

declare(strict_types=1);

namespace Core\QrCode\Renderer;

use Core\QrCode\Matrix\QrMatrix;

/**
 * Rendu vectoriel SVG — résolution infinie, taille de fichier minimale,
 * idéal pour l'affichage web (comme dans la page d'activation 2FA) ou
 * l'impression. Un seul <path> regroupe tous les modules sombres pour
 * garder le fichier compact même sur les grandes versions (40 = 177x177
 * modules).
 */
final class SvgRenderer implements RendererInterface
{
    public function render(QrMatrix $matrix, RenderOptions $options): string
    {
        $moduleSize = $options->moduleSize;
        $margin = $options->margin;
        $size = $matrix->size;
        $dimension = ($size + $margin * 2) * $moduleSize;

        $path = '';
        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                if ($matrix->isDark($x, $y)) {
                    $px = ($x + $margin) * $moduleSize;
                    $py = ($y + $margin) * $moduleSize;
                    $path .= "M{$px},{$py}h{$moduleSize}v{$moduleSize}h-{$moduleSize}z";
                }
            }
        }

        $dark = htmlspecialchars($options->darkColor->toHex(), ENT_QUOTES);
        $light = htmlspecialchars($options->lightColor->toHex(), ENT_QUOTES);

        return sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %1$d %1$d" width="%1$d" height="%1$d" shape-rendering="crispEdges">'
                . '<rect width="100%%" height="100%%" fill="%2$s"/>'
                . '<path fill="%3$s" d="%4$s"/>'
                . '</svg>',
            $dimension,
            $light,
            $dark,
            $path
        );
    }
}