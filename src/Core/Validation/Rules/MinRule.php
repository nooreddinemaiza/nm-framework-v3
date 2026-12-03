<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

use Core\Validation\RuleInterface;

final class MinRule implements RuleInterface
{
    public function __construct(private readonly int|float $min)
    {
    }

    public function passes(string $field, mixed $value, array $data): bool
    {
        if ($value === null || $value === '') {
            return true;
        }

        return match (true) {
            is_numeric($value) => (float) $value >= $this->min,
            is_string($value)  => mb_strlen($value) >= $this->min,
            is_array($value)   => count($value) >= $this->min,
            default             => false,
        };
    }

    public function message(string $field): string
    {
        return "Le champ {$field} doit être supérieur ou égal à {$this->min}.";
    }
}