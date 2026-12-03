<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

final class TimezoneRule extends AbstractEachRule
{
    protected function check(mixed $value, array $data): bool
    {
        return is_string($value) && in_array($value, timezone_identifiers_list(), true);
    }

    protected function text(string $field): string
    {
        return "Le champ {$field} doit être un fuseau horaire valide";
    }
}
