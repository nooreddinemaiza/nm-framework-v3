<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

final class JsonRule extends AbstractEachRule
{
    protected function check(mixed $value, array $data): bool
    {
        if (!is_string($value)) {
            return false;
        }

        json_decode($value);

        return json_last_error() === JSON_ERROR_NONE;
    }

    protected function text(string $field): string
    {
        return "Le champ {$field} doit être un JSON valide";
    }
}
