<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

use Core\Validation\RuleInterface;

/**
 * Tableau dont tous les éléments sont uniques.
 */
final class DistinctRule implements RuleInterface
{
    public function passes(string $field, mixed $value, array $data): bool
    {
        if ($value === null || $value === '') {
            return true;
        }

        if (!is_array($value)) {
            return false;
        }

        $normalized = array_map(
            static fn ($item) => is_scalar($item) || $item === null ? (string) $item : serialize($item),
            $value,
        );

        return count($normalized) === count(array_unique($normalized));
    }

    public function message(string $field): string
    {
        return "Le champ {$field} doit être un tableau sans valeurs en double.";
    }
}
