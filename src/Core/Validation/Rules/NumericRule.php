<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

final class NumericRule extends AbstractEachRule
{
    protected function check(mixed $value, array $data): bool
    {
        return is_numeric($value);
    }

    protected function text(string $field): string
    {
        return "Le champ {$field} doit être numérique";
    }
}
