<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

final class TimeRule extends AbstractEachRule
{
    protected function check(mixed $value, array $data): bool
    {
        return preg_match('/^([01]?[0-9]|2[0-3]):[0-5][0-9](:[0-5][0-9])?$/D', self::str($value)) === 1;
    }

    protected function text(string $field): string
    {
        return "Le champ {$field} doit être une heure valide (format : HH:MM ou HH:MM:SS)";
    }
}
