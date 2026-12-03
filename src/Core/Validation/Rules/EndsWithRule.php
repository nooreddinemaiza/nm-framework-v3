<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

final class EndsWithRule extends AbstractEachRule
{
    public function __construct(private readonly string $suffix)
    {
    }

    protected function check(mixed $value, array $data): bool
    {
        return str_ends_with(self::str($value), $this->suffix);
    }

    protected function text(string $field): string
    {
        return "Le champ {$field} doit se terminer par '{$this->suffix}'";
    }
}
