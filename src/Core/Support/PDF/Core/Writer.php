<?php
declare(strict_types=1);

namespace Core\Support\PDF\Core;

use Core\Support\PDF\Exception\PdfException;
use Core\Support\PDF\Text\Utf8;

/** Sérialiseur bas niveau : objets numérotés, table xref, trailer. Ne connaît ni pages ni polices. */
final class Writer
{
    /** @var array<int, ?string> index = id - 1 */
    private array $objects = [];

    public function reserve(): int
    {
        $this->objects[] = null;
        return count($this->objects);
    }

    public function set(int $id, string $body): void
    {
        if (!array_key_exists($id - 1, $this->objects)) {
            throw new PdfException('Objet inconnu.');
        }
        $this->objects[$id - 1] = $body;
    }

    public function add(string $body): int
    {
        $id = $this->reserve();
        $this->set($id, $body);
        return $id;
    }

    public function stream(string $dictExtra, string $data): int
    {
        return $this->add('<< /Length ' . strlen($data) . ' ' . $dictExtra . " >>\nstream\n" . $data . "\nendstream");
    }

    /** Chaîne PDF « text string » : UTF-16BE hexadécimal, aucun caractère à échapper. */
    public static function textString(string $utf8): string
    {
        return '<FEFF' . strtoupper(bin2hex(Utf8::convert($utf8, 'UTF-16BE'))) . '>';
    }

    public function render(int $rootId, int $infoId): string
    {
        $out = "%PDF-1.7\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($this->objects as $i => $body) {
            if ($body === null) {
                throw new PdfException('Objet réservé jamais défini.');
            }
            $offsets[] = strlen($out);
            $out .= ($i + 1) . " 0 obj\n" . $body . "\nendobj\n";
        }
        $size = count($offsets) + 1;
        $xref = strlen($out);
        $out .= "xref\n0 $size\n0000000000 65535 f \n";
        foreach ($offsets as $off) {
            $out .= sprintf("%010d 00000 n \n", $off);
        }
        $id = md5($out);
        return $out . "trailer\n<< /Size $size /Root $rootId 0 R /Info $infoId 0 R /ID [<$id> <$id>] >>\nstartxref\n$xref\n%%EOF\n";
    }
}
