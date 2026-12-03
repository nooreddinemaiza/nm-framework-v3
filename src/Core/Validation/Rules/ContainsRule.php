<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

final class ContainsRule extends AbstractEachRule
{
    public function __construct(private readonly string $needle)
    {
    }

    protected function check(mixed $value, array $data): bool
    {
        return str_contains(self::str($value), $this->needle);
    }

    protected function text(string $field): string
    {
        return "Le champ {$field} doit contenir '{$this->needle}'";
    }
}
