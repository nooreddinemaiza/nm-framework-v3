<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

use Core\Validation\RuleInterface;

/**
 * Valeur numérique, longueur de chaîne ou nombre d'éléments compris entre $min et $max (inclus).
 */
final class BetweenRule implements RuleInterface
{
    public function __construct(
        private readonly int|float $min,
        private readonly int|float $max,
    ) {
    }

    public function passes(string $field, mixed $value, array $data): bool
    {
        if ($value === null || $value === '') {
            return true;
        }

        $size = match (true) {
            is_numeric($value) => (float) $value,
            is_string($value)  => mb_strlen($value),
            is_array($value)   => count($value),
            default            => null,
        };

        return $size !== null && $size >= $this->min && $size <= $this->max;
    }

    public function message(string $field): string
    {
        return "Le champ {$field} doit être compris entre {$this->min} et {$this->max}.";
    }
}
