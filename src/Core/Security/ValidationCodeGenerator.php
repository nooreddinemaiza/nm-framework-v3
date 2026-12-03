<?php

declare(strict_types=1);

namespace Core\Security;

use InvalidArgumentException;

final class ValidationCodeGenerator implements ValidationCodeGeneratorInterface
{
    public function generate(ValidationCodeFormat $format = ValidationCodeFormat::NUMERIC, int $length = 6): string
    {
        return $this->generateFromCharset($format->charset(), $length);
    }

    public function generateFromCharset(string $charset, int $length): string
    {
        if ($length < 1) {
            throw new InvalidArgumentException('La longueur doit être supérieure à 0.');
        }

        $charsetLength = strlen($charset);

        if ($charsetLength < 2) {
            throw new InvalidArgumentException('Le charset doit contenir au moins 2 caractères.');
        }

        $code = '';
        $max  = $charsetLength - 1;

        for ($i = 0; $i < $length; $i++) {
            // random_int est cryptographiquement sûr et sans biais modulo (contrairement à mt_rand % n).
            $code .= $charset[random_int(0, $max)];
        }

        return $code;
    }

    public function generateNumeric(int $length = 6): string
    {
        return $this->generate(ValidationCodeFormat::NUMERIC, $length);
    }

    public function generateHumanReadable(int $length = 8): string
    {
        return $this->generate(ValidationCodeFormat::ALPHANUMERIC_SAFE, $length);
    }

    public function generateGrouped(
        int $length = 6,
        int $groupSize = 3,
        string $separator = '-',
        ValidationCodeFormat $format = ValidationCodeFormat::NUMERIC,
    ): string {
        $code = $this->generate($format, $length);

        return implode($separator, str_split($code, $groupSize));
    }
}