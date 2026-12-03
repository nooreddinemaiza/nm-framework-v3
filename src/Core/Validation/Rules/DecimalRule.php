<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

final class DecimalRule extends AbstractEachRule
{
    protected function check(mixed $value, array $data): bool
    {
        return preg_match('/^-?\d+(\.\d+)?$/D', self::str($value)) === 1;
    }

    protected function text(string $field): string
    {
        return "Le champ {$field} doit être un nombre décimal";
    }
}
