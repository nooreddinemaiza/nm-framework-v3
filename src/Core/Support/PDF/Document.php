<?php
declare(strict_types=1);

namespace Core\Support\PDF;

use Core\Support\PDF\Content\ContentStream;
use Core\Support\PDF\Core\Writer;
use Core\Support\PDF\Exception\PdfException;
use Core\Support\PDF\Font\FontInterface;
use Core\Support\PDF\Font\StandardFont;
use Core\Support\PDF\Image\PngImage;
use Core\Support\PDF\Layout\TextWrapper;
use Core\Support\PDF\Security\Limits;
use Core\Support\PDF\Text\Utf8;

/**
 * Façade principale. Le PDF produit ne contient jamais : JavaScript, actions, liens,
 * fichiers embarqués, formulaires, polices externes ni images distantes. Les PNG locaux
 * validés sont intégrés comme ressources raster aplaties sur fond blanc.
 */
final class Document
{
    private const META_KEYS = ['title' => 'Title', 'author' => 'Author', 'subject' => 'Subject', 'creator' => 'Creator'];

    /** @var Page[] */
    private array $pages = [];
    private array $meta = [];
    private ?Page $current = null;
    private float $margin = 50.0;
    private float $cursorY = 50.0;
    private array $pageSize = PageSize::A4;
    private readonly Limits $limits;
    private readonly FontInterface $defaultFont;
    private readonly \DateTimeInterface $now;

    public function __construct(
        ?Limits $limits = null,
        ?FontInterface $defaultFont = null,
        private readonly bool $compress = true,
        ?\DateTimeInterface $now = null,
    ) {
        $this->limits = $limits ?? new Limits();
        $this->defaultFont = $defaultFont ?? StandardFont::helvetica();
        $this->now = $now ?? new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }

    public function setMetadata(array $meta): static
    {
        foreach ($meta as $key => $value) {
            if (!is_string($key) || !isset(self::META_KEYS[$key]) || !is_string($value)) {
                throw new PdfException('Métadonnée non autorisée.');
            }
            $this->meta[$key] = Utf8::truncate($value, 255);
        }
        return $this;
    }

    public function setMargin(float $points): static
    {
        if (!is_finite($points) || $points < 0 || $points > 200) {
            throw new PdfException('Marge hors limites (0–200).');
        }
        $this->margin = $points;
        return $this;
    }

    /** Format des prochaines pages. @param array{0:float|int,1:float|int} $size */
    public function setPageSize(array $size, bool $landscape = false): static
    {
        $this->pageSize = PageSize::resolve($size, $landscape);
        return $this;
    }

    public function addPage(): Page
    {
        if (count($this->pages) >= $this->limits->maxPages) {
            throw new PdfException('Nombre maximal de pages atteint.');
        }
        [$w, $h] = $this->pageSize;
        $this->pages[] = $this->current = new Page($w, $h, $this->limits, $this->defaultFont);
        $this->cursorY = $this->margin;
        return $this->current;
    }

    /** Écriture « au fil de l'eau » avec retour à la ligne et saut de page automatiques. */
    public function write(string $utf8, float $size = 12.0, ?FontInterface $font = null, float $lineHeight = 1.35): static
    {
        $font ??= $this->defaultFont;
        if (strlen($utf8) > $this->limits->maxInputBytes) {
            throw new PdfException('Texte trop volumineux.');
        }
        $page = $this->current ?? $this->addPage();
        $page->setFont($font, $size);
        $lines = TextWrapper::wrap($font, $font->encode($utf8), $size, $page->width - 2 * $this->margin);
        foreach ($lines as $line) {
            if ($this->cursorY + $size * $lineHeight > $page->height - $this->margin) {
                $page = $this->addPage();
                $page->setFont($font, $size);
            }
            $page->textEncoded($line, $this->margin, $this->cursorY + $size);
            $this->cursorY += $size * $lineHeight;
        }
        $this->cursorY += $size * 0.5;
        return $this;
    }

    public function render(): string
    {
        if ($this->pages === []) {
            throw new PdfException('Le document ne contient aucune page.');
        }
        $w = new Writer();
        $pagesId = $w->reserve();
        $rootId = $w->add("<< /Type /Catalog /Pages $pagesId 0 R >>");

        $fontIds = [];
        $kids = [];
        foreach ($this->pages as $page) {
            $res = '';
            foreach ($page->fonts() as $name => $font) {
                $fontIds[$font->name()] ??= $w->add('<< /Type /Font /Subtype /Type1 /BaseFont /' . $font->name() . ' /Encoding /WinAnsiEncoding >>');
                $res .= "/$name {$fontIds[$font->name()]} 0 R ";
            }
            $imageResources = '';
            foreach ($page->images() as $name => $image) {
                $compressed = gzcompress($image->rgb, 6);
                if ($compressed === false) {
                    throw new PdfException('Échec de compression de l’image PNG.');
                }
                $imageId = $w->stream(
                    '/Type /XObject /Subtype /Image /Width ' . $image->width
                    . ' /Height ' . $image->height
                    . ' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /FlateDecode',
                    $compressed,
                );
                $imageResources .= "/$name {$imageId} 0 R ";
            }
            [$data, $filter] = $page->content()->build($this->compress);
            $contentId = $w->stream($filter, $data);
            $kids[] = $w->add(sprintf(
                '<< /Type /Page /Parent %d 0 R /MediaBox [0 0 %s %s] /Resources << /Font << %s>> /XObject << %s>> >> /Contents %d 0 R >>',
                $pagesId,
                ContentStream::num($page->width),
                ContentStream::num($page->height),
                $res,
                $imageResources,
                $contentId,
            ));
        }
        $w->set($pagesId, sprintf(
            '<< /Type /Pages /Count %d /Kids [%s] >>',
            count($kids),
            implode(' ', array_map(static fn (int $id): string => "$id 0 R", $kids)),
        ));

        $info = '<< /Producer (SecurePdf) /CreationDate (D:' . $this->now->format('YmdHis') . 'Z)';
        foreach ($this->meta as $key => $value) {
            $info .= ' /' . self::META_KEYS[$key] . ' ' . Writer::textString($value);
        }
        $infoId = $w->add($info . ' >>');

        $pdf = $w->render($rootId, $infoId);
        if (strlen($pdf) > $this->limits->maxOutputBytes) {
            throw new PdfException('Le PDF dépasse la taille maximale autorisée.');
        }
        return $pdf;
    }
}
