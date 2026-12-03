<?php

declare(strict_types=1);

namespace Core\Support\PDF\Image;

use Core\Support\PDF\Exception\PdfException;

final class PngImage
{
    private function __construct(
        public readonly int $width,
        public readonly int $height,
        public readonly string $rgb,
    ) {
    }

    public static function fromFile(string $path): self
    {
        $size = filesize($path);
        if ($size === false || $size < 33 || $size > 5_000_000) {
            throw new PdfException('Fichier PNG absent ou trop volumineux.');
        }
        $png = file_get_contents($path);
        if (!is_string($png) || !str_starts_with($png, "\x89PNG\r\n\x1A\n")) {
            throw new PdfException('Image PNG invalide.');
        }

        $offset = 8;
        $width = $height = $bitDepth = $colorType = null;
        $palette = '';
        $transparency = '';
        $compressed = '';
        $seenHeader = $seenEnd = false;
        $idatEnded = false;
        $length = strlen($png);

        while ($offset + 12 <= $length) {
            $chunkLength = unpack('Nlength', substr($png, $offset, 4))['length'];
            $offset += 4;
            if ($chunkLength > 5_000_000 || $offset + 8 + $chunkLength > $length) {
                throw new PdfException('Bloc PNG invalide ou trop volumineux.');
            }
            $type = substr($png, $offset, 4);
            $data = substr($png, $offset + 4, $chunkLength);
            $crc = unpack('Ncrc', substr($png, $offset + 4 + $chunkLength, 4))['crc'];
            if (sprintf('%u', crc32($type . $data)) !== sprintf('%u', $crc)) {
                throw new PdfException('Contrôle d’intégrité PNG invalide.');
            }
            $offset += 8 + $chunkLength;

            if ($type === 'IHDR') {
                if ($seenHeader || $chunkLength !== 13) {
                    throw new PdfException('En-tête PNG invalide.');
                }
                $header = unpack('Nwidth/Nheight/Cdepth/Ctype/Ccompression/Cfilter/Cinterlace', $data);
                $width = $header['width'];
                $height = $header['height'];
                $bitDepth = $header['depth'];
                $colorType = $header['type'];
                if ($width < 1 || $height < 1 || $width > 2048 || $height > 2048 || $width * $height > 2_000_000
                    || $bitDepth !== 8 || !in_array($colorType, [2, 3, 6], true)
                    || $header['compression'] !== 0 || $header['filter'] !== 0 || $header['interlace'] !== 0) {
                    throw new PdfException('Format PNG non pris en charge ou hors limites.');
                }
                $seenHeader = true;
                continue;
            }

            if (!$seenHeader) {
                throw new PdfException('L’en-tête PNG doit être le premier bloc.');
            }
            if ($type === 'PLTE') {
                if ($chunkLength < 3 || $chunkLength > 768 || $chunkLength % 3 !== 0) {
                    throw new PdfException('Palette PNG invalide.');
                }
                $palette = $data;
            } elseif ($type === 'tRNS') {
                $transparency = $data;
            } elseif ($type === 'IDAT') {
                if ($idatEnded || strlen($compressed) + $chunkLength > 5_000_000) {
                    throw new PdfException('Données PNG mal formées ou trop volumineuses.');
                }
                $compressed .= $data;
            } elseif ($type === 'IEND') {
                if ($chunkLength !== 0) {
                    throw new PdfException('Fin PNG invalide.');
                }
                $seenEnd = true;
                break;
            } else {
                if ($type !== 'IHDR' && $type !== 'PLTE' && $type !== 'tRNS' && $type !== 'IDAT') {
                    $idatEnded = $compressed !== '';
                    if (ord($type[0]) >= 65 && ord($type[0]) <= 90) {
                        throw new PdfException('Bloc PNG critique non pris en charge.');
                    }
                }
            }
        }

        if (!$seenHeader || !$seenEnd || $compressed === '' || ($colorType === 3 && $palette === '')) {
            throw new PdfException('Image PNG incomplète.');
        }
        if ($transparency !== '' && (
            $colorType !== 3 || strlen($transparency) > intdiv(strlen($palette), 3)
        )) {
            throw new PdfException('Transparence PNG invalide.');
        }

        $channels = match ($colorType) {
            2 => 3,
            3 => 1,
            6 => 4,
        };
        $rowBytes = $width * $channels;
        $expectedLength = $height * ($rowBytes + 1);
        $raw = gzuncompress($compressed, $expectedLength);
        if (!is_string($raw) || strlen($raw) !== $expectedLength) {
            throw new PdfException('Données PNG compressées invalides.');
        }

        $decoded = '';
        $previous = array_fill(0, $rowBytes, 0);
        $cursor = 0;
        for ($y = 0; $y < $height; $y++) {
            $filter = ord($raw[$cursor++]);
            $scanline = array_values(unpack('C*', substr($raw, $cursor, $rowBytes)));
            $cursor += $rowBytes;
            if ($filter > 4) {
                throw new PdfException('Filtre PNG inconnu.');
            }
            for ($x = 0; $x < $rowBytes; $x++) {
                $left = $x >= $channels ? $scanline[$x - $channels] : 0;
                $above = $previous[$x];
                $upperLeft = $x >= $channels ? $previous[$x - $channels] : 0;
                $predictor = match ($filter) {
                    0 => 0,
                    1 => $left,
                    2 => $above,
                    3 => intdiv($left + $above, 2),
                    4 => self::paeth($left, $above, $upperLeft),
                };
                $scanline[$x] = ($scanline[$x] + $predictor) & 0xFF;
            }
            $previous = $scanline;

            for ($x = 0; $x < $width; $x++) {
                if ($colorType === 3) {
                    $index = $scanline[$x];
                    $paletteOffset = $index * 3;
                    if ($paletteOffset + 2 >= strlen($palette)) {
                        throw new PdfException('Index de palette PNG hors limites.');
                    }
                    $red = ord($palette[$paletteOffset]);
                    $green = ord($palette[$paletteOffset + 1]);
                    $blue = ord($palette[$paletteOffset + 2]);
                    $alpha = ord($transparency[$index] ?? "\xFF");
                } else {
                    $pixelOffset = $x * $channels;
                    $red = $scanline[$pixelOffset];
                    $green = $scanline[$pixelOffset + 1];
                    $blue = $scanline[$pixelOffset + 2];
                    $alpha = $colorType === 6 ? $scanline[$pixelOffset + 3] : 255;
                }
                if ($alpha !== 255) {
                    $red = intdiv($red * $alpha + 255 * (255 - $alpha) + 127, 255);
                    $green = intdiv($green * $alpha + 255 * (255 - $alpha) + 127, 255);
                    $blue = intdiv($blue * $alpha + 255 * (255 - $alpha) + 127, 255);
                }
                $decoded .= chr($red) . chr($green) . chr($blue);
            }
        }

        return new self($width, $height, $decoded);
    }

    private static function paeth(int $left, int $above, int $upperLeft): int
    {
        $base = $left + $above - $upperLeft;
        $leftDistance = abs($base - $left);
        $aboveDistance = abs($base - $above);
        $upperLeftDistance = abs($base - $upperLeft);

        if ($leftDistance <= $aboveDistance && $leftDistance <= $upperLeftDistance) {
            return $left;
        }
        return $aboveDistance <= $upperLeftDistance ? $above : $upperLeft;
    }
}
