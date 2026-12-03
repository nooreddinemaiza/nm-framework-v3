<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

final class LongitudeRule extends AbstractEachRule
{
    protected function check(mixed $value, array $data): bool
    {
        return is_numeric($value) && (float) $value >= -180 && (float) $value <= 180;
    }

    protected function text(string $field): string
    {
        return "Le champ {$field} doit être une longitude valide (entre -180 et 180)";
    }
}
