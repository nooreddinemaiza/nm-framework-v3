<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

final class AlphaDashRule extends AbstractEachRule
{
    protected function check(mixed $value, array $data): bool
    {
        return preg_match('/^[a-zA-Z0-9_-]+$/D', self::str($value)) === 1;
    }

    protected function text(string $field): string
    {
        return "Le champ {$field} ne peut contenir que des lettres, chiffres, tirets et underscores";
    }
}
