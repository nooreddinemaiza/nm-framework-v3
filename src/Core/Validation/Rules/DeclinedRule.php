<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

/**
 * Inverse de 'accepted' : "no", "off", "0", "false", 0, false.
 */
final class DeclinedRule extends AbstractEachRule
{
    protected function check(mixed $value, array $data): bool
    {
        if (is_string($value)) {
            $value = strtolower(trim($value));
        }

        return in_array($value, ['no', 'off', '0', 'false', 0, false], true);
    }

    protected function text(string $field): string
    {
        return "Le champ {$field} doit être refusé";
    }
}
