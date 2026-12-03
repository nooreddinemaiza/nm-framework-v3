<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

final class LatitudeRule extends AbstractEachRule
{
    protected function check(mixed $value, array $data): bool
    {
        return is_numeric($value) && (float) $value >= -90 && (float) $value <= 90;
    }

    protected function text(string $field): string
    {
        return "Le champ {$field} doit être une latitude valide (entre -90 et 90)";
    }
}
