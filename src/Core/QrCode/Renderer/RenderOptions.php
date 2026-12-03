<?php

declare(strict_types=1);

namespace Core\QrCode\Renderer;

use Core\QrCode\Exception\QrCodeException;

/**
 * Options de rendu communes à tous les renderers (SVG, PNG, ASCII...).
 * Immuable — utilisez les méthodes with...() pour dériver une variante.
 *
 * La marge (quiet zone) par défaut est de 4 modules, la valeur minimale
 * recommandée par la norme ISO/IEC 18004 pour garantir la lisibilité par
 * les lecteurs optiques : la réduire expose à des QR codes qui scannent
 * mal, voire pas du tout, selon l'appareil.
 */
final class RenderOptions
{
    public function __construct(
        public readonly int $moduleSize = 8,
        public readonly int $margin = 4,
        public readonly Color $darkColor = new Color(0, 0, 0),
        public readonly Color $lightColor = new Color(255, 255, 255),
        public readonly ?LogoOverlay $logo = null,
    ) {
        if ($moduleSize < 1) {
            throw QrCodeException::invalidRenderOption('moduleSize doit être >= 1.');
        }
        if ($margin < 0) {
            throw QrCodeException::invalidRenderOption('margin doit être >= 0.');
        }
    }

    public function withModuleSize(int $size): self
    {
        return new self($size, $this->margin, $this->darkColor, $this->lightColor, $this->logo);
    }

    public function withMargin(int $margin): self
    {
        return new self($this->moduleSize, $margin, $this->darkColor, $this->lightColor, $this->logo);
    }

    public function withColors(Color $dark, Color $light): self
    {
        return new self($this->moduleSize, $this->margin, $dark, $light, $this->logo);
    }

    /**
     * Superpose un logo au centre du QR code. Recommandé uniquement avec un
     * niveau de correction Q ou H (voir EccLevel), sous peine de rendre le
     * code illisible si le logo masque trop de codewords.
     */
    public function withLogo(LogoOverlay $logo): self
    {
        return new self($this->moduleSize, $this->margin, $this->darkColor, $this->lightColor, $logo);
    }
}