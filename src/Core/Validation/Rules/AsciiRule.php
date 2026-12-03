<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

final class AsciiRule extends AbstractEachRule
{
    protected function check(mixed $value, array $data): bool
    {
        return is_scalar($value) && mb_check_encoding((string) $value, 'ASCII');
    }

    protected function text(string $field): string
    {
        return "Le champ {$field} ne doit contenir que des caractères ASCII";
    }
}
