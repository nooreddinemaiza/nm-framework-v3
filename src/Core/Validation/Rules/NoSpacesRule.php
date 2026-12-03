<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

final class NoSpacesRule extends AbstractEachRule
{
    protected function check(mixed $value, array $data): bool
    {
        return preg_match('/\s/', self::str($value)) !== 1;
    }

    protected function text(string $field): string
    {
        return "Le champ {$field} ne doit pas contenir d'espaces";
    }
}
