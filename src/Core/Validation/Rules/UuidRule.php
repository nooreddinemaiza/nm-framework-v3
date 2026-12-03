<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

final class UuidRule extends AbstractEachRule
{
    protected function check(mixed $value, array $data): bool
    {
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD', self::str($value)) === 1;
    }

    protected function text(string $field): string
    {
        return "Le champ {$field} doit être un UUID valide";
    }
}
