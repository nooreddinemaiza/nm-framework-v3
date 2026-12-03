<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

final class PostalCodeRule extends AbstractEachRule
{
    protected function check(mixed $value, array $data): bool
    {
        return preg_match('/^[0-9]{5}$/D', self::str($value)) === 1;
    }

    protected function text(string $field): string
    {
        return "Le champ {$field} est invalide (5 chiffres)";
    }
}
