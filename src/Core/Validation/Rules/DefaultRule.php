<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

use Core\Validation\DefaultValueRuleInterface;

final class DefaultRule implements DefaultValueRuleInterface
{
    public function __construct(private readonly string $value)
    {
    }

    public function passes(string $field, mixed $value, array $data): bool
    {
        return true;
    }

    public function message(string $field): string
    {
        return '';
    }

    public function defaultValue(): mixed
    {
        return $this->value;
    }
}
