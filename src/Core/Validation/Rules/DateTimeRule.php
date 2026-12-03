<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

use DateTime;

final class DateTimeRule extends AbstractEachRule
{
    private const FORMATS = ['Y-m-d H:i:s', 'Y-m-d\TH:i:s', 'Y-m-d H:i', 'Y-m-d\TH:i'];

    protected function check(mixed $value, array $data): bool
    {
        if (!is_scalar($value)) {
            return false;
        }

        $value = (string) $value;

        foreach (self::FORMATS as $format) {
            $date = DateTime::createFromFormat($format, $value);

            if ($date !== false && $date->format($format) === $value) {
                return true;
            }
        }

        return false;
    }

    protected function text(string $field): string
    {
        return "Le champ {$field} doit être une date/heure valide (format : YYYY-MM-DD HH:MM:SS)";
    }
}
