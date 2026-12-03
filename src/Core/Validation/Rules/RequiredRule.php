<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

use Core\Validation\RuleInterface;

final class RequiredRule implements RuleInterface
{
    public function passes(string $field, mixed $value, array $data): bool
    {
        if ($value === null) {
            return false;
        }

        if (is_string($value) && trim($value) === '') {
            return false;
        }

        if (is_array($value) && $value === []) {
            return false;
        }

        return true;
    }

    public function message(string $field): string
    {
        return "Le champ {$field} est requis.";
    }
}