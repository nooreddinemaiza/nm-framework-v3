<?php
declare(strict_types=1);

namespace Core\Support\PDF\Font;

use Core\Support\PDF\Text\Utf8;

/**
 * Polices standard PDF (Helvetica, Times, Courier) : aucun fichier de police,
 * donc aucune surface d'attaque de parsing. Encodage WinAnsi (Latin-1 étendu : français OK).
 * Largeurs ASCII exactes ; lettres accentuées = largeur de la lettre de base.
 */
final class StandardFont implements FontInterface
{
    private const FOLD_C0 = 'AAAAAAMCEEEEIIIIDNOOOOO+OUUUUYPb';
    private const FOLD_E0 = 'aaaaaamceeeeiiiionooooo+ouuuuypy';

    private function __construct(
        private readonly string $name,
        private readonly ?array $ascii,
        private readonly array $special,
        private readonly int $default,
        private readonly ?int $mono = null,
    ) {
    }

    public static function helvetica(): self
    {
        return new self('Helvetica', [
            278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278,
            556, 556, 556, 556, 556, 556, 556, 556, 556, 556,
            278, 278, 584, 584, 584, 556, 1015,
            667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611,
            278, 278, 278, 469, 556, 333,
            556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556, 556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500,
            334, 260, 334, 584,
        ], [0x80 => 556, 0x85 => 1000, 0x91 => 222, 0x92 => 222, 0x93 => 333, 0x94 => 333, 0x95 => 350,
            0x96 => 556, 0x97 => 1000, 0x9C => 944, 0xA0 => 278, 0xA9 => 737, 0xAB => 556, 0xB0 => 400, 0xBB => 556], 556);
    }

    public static function times(): self
    {
        return new self('Times-Roman', [
            250, 333, 408, 500, 500, 833, 778, 180, 333, 333, 500, 564, 250, 333, 250, 278,
            500, 500, 500, 500, 500, 500, 500, 500, 500, 500,
            278, 278, 564, 564, 564, 444, 921,
            722, 667, 667, 722, 611, 556, 722, 722, 333, 389, 722, 611, 889, 722, 722, 556, 722, 667, 556, 611, 722, 722, 944, 722, 722, 611,
            333, 278, 333, 469, 500, 333,
            444, 500, 444, 500, 444, 333, 500, 500, 278, 278, 500, 278, 778, 500, 500, 500, 500, 333, 389, 278, 500, 500, 722, 500, 500, 444,
            480, 200, 480, 541,
        ], [0x80 => 500, 0x85 => 1000, 0x91 => 333, 0x92 => 333, 0x93 => 444, 0x94 => 444, 0x95 => 350,
            0x96 => 500, 0x97 => 1000, 0x9C => 722, 0xA0 => 250, 0xA9 => 760, 0xAB => 500, 0xB0 => 400, 0xBB => 500], 500);
    }

    public static function courier(): self
    {
        return new self('Courier', null, [], 600, 600);
    }

    public function name(): string
    {
        return $this->name;
    }

    public function encode(string $utf8): string
    {
        $s = str_replace(["\r\n", "\r", "\t"], ["\n", "\n", ' '], $utf8);
        $s = preg_replace('/[\x00-\x09\x0B-\x1F\x7F]/', '', $s) ?? '';
        $out = Utf8::convert($s, 'Windows-1252', true);
        return $out; // caractères non représentables → "?"
    }

    public function width(string $encoded): float
    {
        $total = 0;
        for ($i = 0, $n = strlen($encoded); $i < $n; $i++) {
            $total += $this->byteWidth(ord($encoded[$i]));
        }
        return (float) $total;
    }

    private function byteWidth(int $b): int
    {
        if ($this->mono !== null) {
            return $this->mono;
        }
        if ($b >= 32 && $b <= 126) {
            return $this->ascii[$b - 32];
        }
        if ($b >= 0xC0) {
            $fold = $b < 0xE0 ? self::FOLD_C0[$b - 0xC0] : self::FOLD_E0[$b - 0xE0];
            return $this->ascii[ord($fold) - 32];
        }
        return $this->special[$b] ?? $this->default;
    }
}
