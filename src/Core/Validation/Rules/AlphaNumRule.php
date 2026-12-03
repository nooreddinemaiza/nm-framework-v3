<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

final class AlphaNumRule extends AbstractEachRule
{
    protected function check(mixed $value, array $data): bool
    {
        return ctype_alnum(self::str($value));
    }

    protected function text(string $field): string
    {
        return "Le champ {$field} ne doit contenir que des lettres et des chiffres";
    }
}
