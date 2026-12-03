<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

final class UlidRule extends AbstractEachRule
{
    protected function check(mixed $value, array $data): bool
    {
        return preg_match('/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/iD', self::str($value)) === 1;
    }

    protected function text(string $field): string
    {
        return "Le champ {$field} doit être un ULID valide";
    }
}
