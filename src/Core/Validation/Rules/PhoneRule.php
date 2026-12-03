<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

final class PhoneRule extends AbstractEachRule
{
    protected function check(mixed $value, array $data): bool
    {
        return preg_match('/^(\+|00)?[0-9]{8,15}$/D', self::str($value)) === 1;
    }

    protected function text(string $field): string
    {
        return "Le champ {$field} est invalide (format : +212612345678)";
    }
}
