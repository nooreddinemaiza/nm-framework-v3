<?php

declare(strict_types=1);

namespace Core\QrCode;

use Core\QrCode\Encoding\Encoder;
use Core\QrCode\Encoding\Segment;
use Core\QrCode\ErrorCorrection\CodewordAssembler;
use Core\QrCode\ErrorCorrection\EccLevel;
use Core\QrCode\Matrix\QrMatrix;
use Core\QrCode\Renderer\RendererInterface;
use Core\QrCode\Renderer\RenderOptions;
use Core\QrCode\Renderer\SvgRenderer;

/**
 * Point d'entrée public du système de QR codes. Génère un code à partir
 * d'un texte, choisit automatiquement la version et peut monter le niveau
 * de correction d'erreur sans coût de taille. Aucune dépendance externe :
 * tout l'algorithme (ISO/IEC 18004) est implémenté nativement.
 *
 * Usage rapide :
 *
 *   $qr = QrCode::for('https://example.com')->withEcc(EccLevel::Q);
 *   file_put_contents('code.svg', $qr->toSvg());
 *
 * L'objet est immuable : chaque `with...()` retourne une nouvelle instance
 * de builder ; rien n'est encodé tant que vous n'appelez pas build()/toX().
 */
final class QrCode
{
    private function __construct(
        private readonly string $data,
        private readonly EccLevel $eccLevel = EccLevel::M,
        private readonly int $minVersion = 1,
        private readonly int $maxVersion = 40,
        private readonly bool $boostEccLevel = true,
        private readonly int $forcedMask = -1,
    ) {}

    public static function for(string $data): self
    {
        return new self($data);
    }

    public function withEcc(EccLevel $level): self
    {
        return new self($this->data, $level, $this->minVersion, $this->maxVersion, $this->boostEccLevel, $this->forcedMask);
    }

    /** Fixe une plage de versions (taille) acceptable, ex. pour un gabarit d'impression donné. */
    public function withVersionRange(int $min, int $max): self
    {
        return new self($this->data, $this->eccLevel, $min, $max, $this->boostEccLevel, $this->forcedMask);
    }

    /** Désactive la montée automatique du niveau de correction d'erreur. */
    public function withoutEccBoost(): self
    {
        return new self($this->data, $this->eccLevel, $this->minVersion, $this->maxVersion, false, $this->forcedMask);
    }

    /** Force un masque spécifique (0-7) au lieu de la sélection automatique par score de pénalité. */
    public function withMask(int $mask): self
    {
        return new self($this->data, $this->eccLevel, $this->minVersion, $this->maxVersion, $this->boostEccLevel, $mask);
    }

    /**
     * Construit la matrice de modules. C'est ici que l'encodage,
     * l'entrelacement Reed-Solomon et le choix du masque ont lieu.
     */
    public function build(): QrMatrix
    {
        $segment = Segment::fromText($this->data);

        $encoded = Encoder::encode(
            $segment,
            $this->eccLevel,
            $this->minVersion,
            $this->maxVersion,
            $this->boostEccLevel,
        );

        $finalCodewords = CodewordAssembler::assemble(
            $encoded['codewords'],
            $encoded['version'],
            $encoded['level'],
        );

        return new QrMatrix($encoded['version'], $encoded['level'], $finalCodewords, $this->forcedMask);
    }

    public function render(RendererInterface $renderer, ?RenderOptions $options = null): string
    {
        return $renderer->render($this->build(), $options ?? new RenderOptions());
    }

    public function toSvg(?RenderOptions $options = null): string
    {
        return $this->render(new SvgRenderer(), $options);
    }

    public function toPng(?RenderOptions $options = null): string
    {
        return $this->render(new \Core\QrCode\Renderer\PngRenderer(), $options);
    }

    public function toAscii(?RenderOptions $options = null): string
    {
        return $this->render(new \Core\QrCode\Renderer\AsciiRenderer(), $options);
    }

    public function toDataUri(?RenderOptions $options = null): string
    {
        $options ??= new RenderOptions();
        $svg = $this->toSvg($options);

        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }
}