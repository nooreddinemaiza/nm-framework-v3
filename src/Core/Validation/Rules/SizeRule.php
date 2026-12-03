<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

use Core\Validation\RuleInterface;

/**
 * Valeur numérique, longueur de chaîne ou nombre d'éléments exactement égal à $size.
 */
final class SizeRule implements RuleInterface
{
    public function __construct(private readonly int|float $size)
    {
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

        return $size !== null && $size == $this->size;
    }

    public function message(string $field): string
    {
        return "Le champ {$field} doit être égal à {$this->size}.";
    }
}
