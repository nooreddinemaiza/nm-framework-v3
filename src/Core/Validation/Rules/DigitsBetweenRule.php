<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

/**
 * Entre $min et $max chiffres.
 */
final class DigitsBetweenRule extends AbstractEachRule
{
    public function __construct(
        private readonly int $min,
        private readonly int $max,
    ) {
    }

    protected function check(mixed $value, array $data): bool
    {
        $text = self::str($value);
        $length = strlen($text);

        return preg_match('/^\d+$/D', $text) === 1 && $length >= $this->min && $length <= $this->max;
    }

    protected function text(string $field): string
    {
        return "Le champ {$field} doit contenir entre {$this->min} et {$this->max} chiffres";
    }
}
