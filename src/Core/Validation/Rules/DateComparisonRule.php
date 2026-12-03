<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

use DateTime;
use InvalidArgumentException;
use Throwable;

/**
 * Compare une date à une date de référence (ou 'today').
 *
 * Opérateurs : '<' (before), '<=' (before_or_equal), '>' (after),
 * '>=' (after_or_equal), '==' (date_equals — comparaison au jour près).
 */
final class DateComparisonRule extends AbstractEachRule
{
    public function __construct(
        private readonly string $operator,
        private readonly string $reference,
    ) {
        if (!in_array($operator, ['<', '<=', '>', '>=', '=='], true)) {
            throw new InvalidArgumentException("Opérateur de date inconnu : {$operator}");
        }
    }

    protected function check(mixed $value, array $data): bool
    {
        try {
            $date = new DateTime(self::str($value));
            $compare = $this->reference === 'today' ? new DateTime() : new DateTime($this->reference);
        } catch (Throwable) {
            return false;
        }

        return match ($this->operator) {
            '<'  => $date < $compare,
            '<=' => $date <= $compare,
            '>'  => $date > $compare,
            '>=' => $date >= $compare,
            '==' => $date->format('Y-m-d') === $compare->format('Y-m-d'),
        };
    }

    protected function text(string $field): string
    {
        $reference = $this->reference === 'today' ? "aujourd'hui" : $this->reference;

        $constraint = match ($this->operator) {
            '<'  => "doit être antérieur à {$reference}",
            '<=' => "doit être antérieur ou égal à {$reference}",
            '>'  => "doit être postérieur à {$reference}",
            '>=' => "doit être postérieur ou égal à {$reference}",
            '==' => "doit être égal à {$reference}",
        };

        return "Le champ {$field} {$constraint}";
    }
}
