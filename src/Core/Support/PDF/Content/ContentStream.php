<?php
declare(strict_types=1);

namespace Core\Support\PDF\Content;

use Core\Support\PDF\Exception\PdfException;

/**
 * Construit le flux d'opérateurs d'une page. Seules des opérations de dessin sûres existent :
 * pas de liens, pas d'actions, pas de JavaScript, pas de fichiers embarqués.
 */
final class ContentStream
{
    /** @var string[] */
    private array $ops = [];

    public function __construct(private readonly int $maxOps)
    {
    }

    public static function num(float|int $v): string
    {
        $f = (float) $v;
        if (!is_finite($f) || abs($f) > 1_000_000) {
            throw new PdfException('Valeur numérique invalide ou hors limites.');
        }
        $s = rtrim(rtrim(sprintf('%.3F', $f), '0'), '.'); // %F : indépendant de la locale
        return ($s === '' || $s === '-0') ? '0' : $s;
    }

    /** @return array{0:float,1:float,2:float} */
    public static function parseColor(string $hex): array
    {
        if (!preg_match('/^#([0-9A-Fa-f]{2})([0-9A-Fa-f]{2})([0-9A-Fa-f]{2})$/D', $hex, $m)) {
            throw new PdfException('Couleur attendue au format #RRGGBB.');
        }
        return [hexdec($m[1]) / 255, hexdec($m[2]) / 255, hexdec($m[3]) / 255];
    }

    private function push(string $op): void
    {
        if (count($this->ops) >= $this->maxOps) {
            throw new PdfException('Limite d\'opérations par page dépassée.');
        }
        $this->ops[] = $op;
    }

    public function fillColor(string $hex): void
    {
        [$r, $g, $b] = self::parseColor($hex);
        $this->push(self::num($r) . ' ' . self::num($g) . ' ' . self::num($b) . ' rg');
    }

    public function strokeColor(string $hex): void
    {
        [$r, $g, $b] = self::parseColor($hex);
        $this->push(self::num($r) . ' ' . self::num($g) . ' ' . self::num($b) . ' RG');
    }

    /** $resource est généré en interne (F1, F2…) ; $encoded est écrit en hexadécimal : injection impossible. */
    public function text(string $resource, float $size, float $x, float $y, string $encoded): void
    {
        if (!preg_match('/^F[0-9]{1,3}$/D', $resource)) {
            throw new PdfException('Ressource de police invalide.');
        }
        $this->push(sprintf('BT /%s %s Tf %s %s Td <%s> Tj ET', $resource, self::num($size), self::num($x), self::num($y), strtoupper(bin2hex($encoded))));
    }

    public function line(float $x1, float $y1, float $x2, float $y2, float $width): void
    {
        $this->push(self::num($width) . ' w ' . self::num($x1) . ' ' . self::num($y1) . ' m ' . self::num($x2) . ' ' . self::num($y2) . ' l S');
    }

    public function rect(float $x, float $y, float $w, float $h, string $mode): void
    {
        $op = match ($mode) {
            'stroke' => 'S',
            'fill' => 'f',
            'both' => 'B',
            default => throw new PdfException('Mode de rectangle invalide.'),
        };
        $this->push(self::num($x) . ' ' . self::num($y) . ' ' . self::num($w) . ' ' . self::num($h) . ' re ' . $op);
    }

    public function drawImage(string $resource, float $x, float $y, float $width, float $height, float $pageHeight): void
    {
        if (!preg_match('/^I[0-9]{1,3}$/D', $resource) || $width <= 0 || $height <= 0) {
            throw new PdfException('Ressource ou dimensions d’image invalides.');
        }
        $bottom = $pageHeight - $y - $height;
        $this->push(
            'q ' . self::num($width) . ' 0 0 ' . self::num($height) . ' '
            . self::num($x) . ' ' . self::num($bottom) . ' cm /' . $resource . ' Do Q'
        );
    }

    /** @return array{0:string,1:string} [données, fragment de dictionnaire] */
    public function build(bool $compress): array
    {
        $data = implode("\n", $this->ops);
        if ($compress && function_exists('gzcompress')) {
            $z = gzcompress($data, 6);
            if ($z !== false) {
                return [$z, '/Filter /FlateDecode'];
            }
        }
        return [$data, ''];
    }
}
