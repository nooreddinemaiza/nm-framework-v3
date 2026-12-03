<?php

declare(strict_types=1);

namespace Core\Support\PDF\Text;

use Core\Support\PDF\Exception\PdfException;

final class Utf8
{
    public static function isValid(string $value): bool
    {
        return function_exists('mb_check_encoding')
            ? mb_check_encoding($value, 'UTF-8')
            : preg_match('//u', $value) === 1;
    }

    public static function convert(string $value, string $encoding, bool $transliterate = false): string
    {
        if (!self::isValid($value)) {
            throw new PdfException('Texte UTF-8 invalide.');
        }
        if (function_exists('mb_convert_encoding')) {
            $converted = mb_convert_encoding($value, $encoding, 'UTF-8');
        } else {
            if (!function_exists('iconv')) {
                throw new PdfException('Aucune extension d’encodage UTF-8 n’est disponible.');
            }
            $converted = iconv('UTF-8', $encoding . ($transliterate ? '//TRANSLIT' : ''), $value);
        }
        if (!is_string($converted)) {
            throw new PdfException('Échec de l’encodage du texte.');
        }
        return $converted;
    }

    public static function truncate(string $value, int $length): string
    {
        if (!self::isValid($value)) {
            throw new PdfException('Texte UTF-8 invalide.');
        }
        if (function_exists('mb_substr')) {
            $truncated = mb_substr($value, 0, $length, 'UTF-8');
        } elseif (function_exists('iconv_substr')) {
            $truncated = iconv_substr($value, 0, $length, 'UTF-8');
        } else {
            throw new PdfException('Aucune extension de troncature UTF-8 n’est disponible.');
        }
        if (!is_string($truncated)) {
            throw new PdfException('Échec de la troncature du texte.');
        }
        return $truncated;
    }
}
