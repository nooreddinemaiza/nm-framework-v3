<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

/**
 * Case à cocher « acceptée » (conditions d'utilisation…) : "yes", "on", "1", "true", 1, true.
 * À combiner avec 'required' pour l'imposer ('required|accepted').
 */
final class AcceptedRule extends AbstractEachRule
{
    protected function check(mixed $value, array $data): bool
    {
        if (is_string($value)) {
            $value = strtolower(trim($value));
        }

        return in_array($value, ['yes', 'on', '1', 'true', 1, true], true);
    }

    protected function text(string $field): string
    {
        return "Le champ {$field} doit être accepté";
    }
}
