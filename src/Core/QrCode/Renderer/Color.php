<?php

declare(strict_types=1);

namespace Core\QrCode\Renderer;

/**
 * Couleur RGB immuable utilisée par les rendus (module sombre, module
 * clair, arrière-plan). Volontairement simple — pas de gestion alpha ni
 * d'espaces colorimétriques, un QR code n'en a pas besoin.
 */
final class Color
{
    public function __construct(
        public readonly int $red,
        public readonly int $green,
        public readonly int $blue,
    ) {
        foreach ([$red, $green, $blue] as $channel) {
            if ($channel < 0 || $channel > 255) {
                throw new \InvalidArgumentException('Chaque canal de couleur doit être compris entre 0 et 255.');
            }
        }
    }

    public static function black(): self
    {
        return new self(0, 0, 0);
    }

    public static function white(): self
    {
        return new self(255, 255, 255);
    }

    /** Parse une couleur hexadécimale '#RRGGBB' ou 'RRGGBB'. */
    public static function fromHex(string $hex): self
    {
        $hex = ltrim($hex, '#');
        if (!preg_match('/^[0-9a-fA-F]{6}$/', $hex)) {
            throw new \InvalidArgumentException("Couleur hexadécimale invalide : '{$hex}'.");
        }

        return new self(
            (int) hexdec(substr($hex, 0, 2)),
            (int) hexdec(substr($hex, 2, 2)),
            (int) hexdec(substr($hex, 4, 2)),
        );
    }

    public function toHex(): string
    {
        return sprintf('#%02x%02x%02x', $this->red, $this->green, $this->blue);
    }

    public function toRgbString(): string
    {
        return "rgb({$this->red},{$this->green},{$this->blue})";
    }
}