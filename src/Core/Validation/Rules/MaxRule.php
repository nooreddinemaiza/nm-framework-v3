<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

use Core\Validation\RuleInterface;

final class MaxRule implements RuleInterface
{
    public function __construct(private readonly int|float $max)
    {
    }

    public function passes(string $field, mixed $value, array $data): bool
    {
        if ($value === null || $value === '') {
            return true;
        }

        return match (true) {
            is_numeric($value) => (float) $value <= $this->max,
            is_string($value)  => mb_strlen($value) <= $this->max,
            is_array($value)   => count($value) <= $this->max,
            default             => false,
        };
    }

    public function message(string $field): string
    {
        return "Le champ {$field} doit être inférieur ou égal à {$this->max}.";
    }
}