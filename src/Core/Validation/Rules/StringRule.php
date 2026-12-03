<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

use Core\Validation\RuleInterface;

final class StringRule implements RuleInterface
{
    public function passes(string $field, mixed $value, array $data): bool
    {
        if ($value === null || $value === '') {
            return true;
        }

        return is_string($value);
    }

    public function message(string $field): string
    {
        return "Le champ {$field} doit être une chaîne de caractères.";
    }
}
