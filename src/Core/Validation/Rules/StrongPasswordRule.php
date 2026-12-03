<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

final class StrongPasswordRule extends AbstractEachRule
{
    protected function check(mixed $value, array $data): bool
    {
        $text = self::str($value);

        return strlen($text) >= 8
            && preg_match('/[A-Z]/', $text) === 1
            && preg_match('/[a-z]/', $text) === 1
            && preg_match('/[0-9]/', $text) === 1
            && preg_match('/[^A-Za-z0-9]/', $text) === 1;
    }

    protected function text(string $field): string
    {
        return "Le champ {$field} doit contenir au moins 8 caractères, une majuscule, une minuscule, un chiffre et un caractère spécial";
    }
}
