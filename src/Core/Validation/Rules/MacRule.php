<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

final class MacRule extends AbstractEachRule
{
    protected function check(mixed $value, array $data): bool
    {
        return preg_match('/^([0-9A-Fa-f]{2}[:-]){5}([0-9A-Fa-f]{2})$/D', self::str($value)) === 1;
    }

    protected function text(string $field): string
    {
        return "Le champ {$field} est invalide (format : AA:BB:CC:DD:EE:FF)";
    }
}
