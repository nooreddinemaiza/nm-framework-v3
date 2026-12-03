<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

use InvalidArgumentException;

/**
 * Compare un nombre à une référence : '>' (gt), '>=' (gte), '<' (lt), '<=' (lte).
 */
final class NumberComparisonRule extends AbstractEachRule
{
    public function __construct(
        private readonly string $operator,
        private readonly int|float $reference,
    ) {
        if (!in_array($operator, ['>', '>=', '<', '<='], true)) {
            throw new InvalidArgumentException("Opérateur numérique inconnu : {$operator}");
        }
    }

    protected function check(mixed $value, array $data): bool
    {
        if (!is_numeric($value)) {
            return false;
        }

        $number = (float) $value;

        return match ($this->operator) {
            '>'  => $number > $this->reference,
            '>=' => $number >= $this->reference,
            '<'  => $number < $this->reference,
            '<=' => $number <= $this->reference,
        };
    }

    protected function text(string $field): string
    {
        $constraint = match ($this->operator) {
            '>'  => "doit être supérieur à {$this->reference}",
            '>=' => "doit être supérieur ou égal à {$this->reference}",
            '<'  => "doit être inférieur à {$this->reference}",
            '<=' => "doit être inférieur ou égal à {$this->reference}",
        };

        return "Le champ {$field} {$constraint}";
    }
}
