<?php
declare(strict_types=1);

namespace Core\Support\PDF;

use Core\Support\PDF\Content\ContentStream;
use Core\Support\PDF\Exception\PdfException;
use Core\Support\PDF\Font\FontInterface;
use Core\Support\PDF\Image\PngImage;
use Core\Support\PDF\Layout\TextWrapper;
use Core\Support\PDF\Security\Limits;

/** Une page. Repère utilisateur : origine en HAUT à gauche, unité = point (1/72 pouce). */
final class Page
{
    private ContentStream $content;
    /** @var array<string, array{0:string,1:FontInterface}> nom de police => [ressource, police] */
    private array $fonts = [];
    /** @var array<string, PngImage> */
    private array $images = [];
    private FontInterface $font;
    private float $fontSize = 12.0;

    public function __construct(
        public readonly float $width,
        public readonly float $height,
        private readonly Limits $limits,
        FontInterface $defaultFont,
    ) {
        $this->content = new ContentStream($limits->maxOperatorsPerPage);
        $this->setFont($defaultFont, 12);
    }

    public function setFont(FontInterface $font, float $size): static
    {
        if (!is_finite($size) || $size < 1 || $size > 1000) {
            throw new PdfException('Taille de police hors limites (1–1000).');
        }
        if (!isset($this->fonts[$font->name()])) {
            if (count($this->fonts) >= 50) {
                throw new PdfException('Trop de polices différentes sur une page.');
            }
            $this->fonts[$font->name()] = ['F' . (count($this->fonts) + 1), $font];
        }
        $this->font = $font;
        $this->fontSize = $size;
        return $this;
    }

    public function setColor(string $hex): static
    {
        $this->content->fillColor($hex);
        return $this;
    }

    public function setStrokeColor(string $hex): static
    {
        $this->content->strokeColor($hex);
        return $this;
    }

    /** Écrit une ligne ; $y = ligne de base, mesurée depuis le haut. */
    public function text(string $utf8, float $x, float $y): static
    {
        $this->guard($utf8);
        return $this->textEncoded($this->font->encode($utf8), $x, $y);
    }

    public function textWidth(string $utf8): float
    {
        $this->guard($utf8);
        return $this->font->width($this->font->encode($utf8)) * $this->fontSize / 1000;
    }

    /** Paragraphe avec retour à la ligne ; renvoie le y de la ligne de base suivante. */
    public function paragraph(string $utf8, float $x, float $y, float $maxWidth, float $lineHeight = 1.35): float
    {
        if ($lineHeight < 0.5 || $lineHeight > 5) {
            throw new PdfException('Interligne hors limites.');
        }
        $this->guard($utf8);
        foreach (TextWrapper::wrap($this->font, $this->font->encode($utf8), $this->fontSize, $maxWidth) as $line) {
            $this->textEncoded($line, $x, $y);
            $y += $this->fontSize * $lineHeight;
        }
        return $y;
    }

    public function line(float $x1, float $y1, float $x2, float $y2, float $width = 1.0): static
    {
        $this->content->line($x1, $this->height - $y1, $x2, $this->height - $y2, $width);
        return $this;
    }

    /** @param 'stroke'|'fill'|'both' $mode */
    public function rect(float $x, float $y, float $w, float $h, string $mode = 'stroke'): static
    {
        $this->content->rect($x, $this->height - $y - $h, $w, $h, $mode);
        return $this;
    }

    public function image(PngImage $image, float $x, float $y, float $width, float $height): static
    {
        if (!is_finite($x) || !is_finite($y) || !is_finite($width) || !is_finite($height)
            || $x < 0 || $y < 0 || $width <= 0 || $height <= 0
            || $x + $width > $this->width || $y + $height > $this->height) {
            throw new PdfException('Position ou dimensions de l’image hors page.');
        }
        $resource = 'I' . (count($this->images) + 1);
        $this->images[$resource] = $image;
        $this->content->drawImage($resource, $x, $y, $width, $height, $this->height);

        return $this;
    }

    /** @internal utilisé par Document::write() */
    public function textEncoded(string $encoded, float $x, float $y): static
    {
        if ($encoded !== '') {
            $this->content->text($this->fonts[$this->font->name()][0], $this->fontSize, $x, $this->height - $y, $encoded);
        }
        return $this;
    }

    /** @return array<string, FontInterface> ressource => police */
    public function fonts(): array
    {
        $out = [];
        foreach ($this->fonts as [$res, $font]) {
            $out[$res] = $font;
        }
        return $out;
    }

    /** @return array<string, PngImage> */
    public function images(): array
    {
        return $this->images;
    }

    public function content(): ContentStream
    {
        return $this->content;
    }

    private function guard(string $s): void
    {
        if (strlen($s) > $this->limits->maxInputBytes) {
            throw new PdfException('Texte trop volumineux.');
        }
    }
}
