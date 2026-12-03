<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

final class UrlRule extends AbstractEachRule
{
    protected function check(mixed $value, array $data): bool
    {
        return is_string($value) && filter_var($value, FILTER_VALIDATE_URL) !== false;
    }

    protected function text(string $field): string
    {
        return "Le champ {$field} doit être une URL valide";
    }
}
