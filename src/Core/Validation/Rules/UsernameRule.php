<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

/**
 * 3 à 32 caractères : une lettre, puis lettres / chiffres / underscores.
 */
final class UsernameRule extends AbstractEachRule
{
    protected function check(mixed $value, array $data): bool
    {
        return preg_match('/^[a-zA-Z][a-zA-Z0-9_]{2,31}$/D', self::str($value)) === 1;
    }

    protected function text(string $field): string
    {
        return "Le champ {$field} est invalide (3 à 32 caractères : une lettre, puis lettres, chiffres ou underscores)";
    }
}
