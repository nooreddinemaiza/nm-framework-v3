<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

final class AlphaRule extends AbstractEachRule
{
    protected function check(mixed $value, array $data): bool
    {
        return ctype_alpha(self::str($value));
    }

    protected function text(string $field): string
    {
        return "Le champ {$field} doit contenir uniquement des lettres";
    }
}
