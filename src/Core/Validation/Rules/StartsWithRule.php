<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

final class StartsWithRule extends AbstractEachRule
{
    public function __construct(private readonly string $prefix)
    {
    }

    protected function check(mixed $value, array $data): bool
    {
        return str_starts_with(self::str($value), $this->prefix);
    }

    protected function text(string $field): string
    {
        return "Le champ {$field} doit commencer par '{$this->prefix}'";
    }
}
