<?php

declare(strict_types=1);

namespace Core\QrCode\Renderer;

use Core\QrCode\Exception\QrCodeException;

/**
 * Décrit un logo à superposer au centre d'un QR code (PNG uniquement pour
 * le rendu GD). Le logo n'est jamais posé sur plus de ~25% de la surface
 * par défaut : au-delà, même le niveau de correction H (30%) ne suffit
 * généralement plus à garantir la lecture.
 */
final class LogoOverlay
{
    public function __construct(
        public readonly string $pngPath,
        public readonly float $scale = 0.22,
        public readonly bool $roundBackground = true,
    ) {
        if (!is_file($pngPath)) {
            throw QrCodeException::invalidRenderOption("Fichier logo introuvable : '{$pngPath}'.");
        }
        if ($scale <= 0 || $scale > 0.35) {
            throw QrCodeException::invalidRenderOption(
                "scale doit être compris entre 0 (exclu) et 0.35 — au-delà, la lisibilité n'est plus garantie même en niveau H."
            );
        }
    }
}