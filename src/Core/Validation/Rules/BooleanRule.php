<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

final class BooleanRule extends AbstractEachRule
{
    protected function check(mixed $value, array $data): bool
    {
        return is_bool($value) || in_array($value, [0, 1, '0', '1'], true);
    }

    protected function text(string $field): string
    {
        return "Le champ {$field} doit être un booléen";
    }
}
