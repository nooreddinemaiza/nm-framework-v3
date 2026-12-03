<?php

declare(strict_types=1);

namespace Core\QrCode\Renderer;

use Core\QrCode\Exception\QrCodeException;
use Core\QrCode\Matrix\QrMatrix;

/**
 * Rendu bitmap PNG via l'extension GD — présente dans la quasi-totalité
 * des installations PHP, ce n'est donc pas une "vraie" dépendance externe
 * au sens composer (rien à installer via `composer require`). Utile pour
 * l'e-mail (les clients mail bloquent souvent le SVG) ou l'export vers des
 * outils qui n'acceptent que des rasters.
 */
final class PngRenderer implements RendererInterface
{
    public function render(QrMatrix $matrix, RenderOptions $options): string
    {
        if (!extension_loaded('gd')) {
            throw QrCodeException::invalidRenderOption(
                "L'extension PHP 'gd' est requise pour le rendu PNG mais n'est pas chargée."
            );
        }

        $moduleSize = $options->moduleSize;
        $margin = $options->margin;
        $size = $matrix->size;
        $dimension = ($size + $margin * 2) * $moduleSize;

        $image = imagecreatetruecolor($dimension, $dimension);
        if ($image === false) {
            throw QrCodeException::invalidRenderOption('Échec de création de la surface de rendu GD.');
        }

        $light = imagecolorallocate($image, $options->lightColor->red, $options->lightColor->green, $options->lightColor->blue);
        $dark = imagecolorallocate($image, $options->darkColor->red, $options->darkColor->green, $options->darkColor->blue);

        imagefilledrectangle($image, 0, 0, $dimension - 1, $dimension - 1, $light);

        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                if ($matrix->isDark($x, $y)) {
                    $px = ($x + $margin) * $moduleSize;
                    $py = ($y + $margin) * $moduleSize;
                    imagefilledrectangle($image, $px, $py, $px + $moduleSize - 1, $py + $moduleSize - 1, $dark);
                }
            }
        }

        if ($options->logo !== null) {
            $this->overlayLogo($image, $options, $dimension);
        }

        ob_start();
        imagepng($image);
        $png = ob_get_clean();

        if ($png === false) {
            throw QrCodeException::invalidRenderOption('Échec de l’encodage PNG.');
        }

        return $png;
    }

    private function overlayLogo(\GdImage $image, RenderOptions $options, int $dimension): void
    {
        $logo = $options->logo;
        $source = @imagecreatefrompng($logo->pngPath);
        if ($source === false) {
            throw QrCodeException::invalidRenderOption("Impossible de lire le logo PNG : '{$logo->pngPath}'.");
        }

        $logoSize = (int) round($dimension * $logo->scale);
        $offset = intdiv($dimension - $logoSize, 2);

        if ($logo->roundBackground) {
            $padding = (int) round($logoSize * 0.08);
            $bgSize = $logoSize + $padding * 2;
            $bgOffset = intdiv($dimension - $bgSize, 2);
            $white = imagecolorallocate($image, $options->lightColor->red, $options->lightColor->green, $options->lightColor->blue);
            imagefilledrectangle($image, $bgOffset, $bgOffset, $bgOffset + $bgSize, $bgOffset + $bgSize, $white);
        }

        imagecopyresampled(
            $image,
            $source,
            $offset,
            $offset,
            0,
            0,
            $logoSize,
            $logoSize,
            imagesx($source),
            imagesy($source),
        );

    }
}