<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

use Core\Support\Arr;
use Core\Validation\RuleInterface;
use Core\Validation\Validator;

/**
 * 'new_password' => 'different:old_password'
 */
final class DifferentRule implements RuleInterface
{
    public function __construct(private readonly string $otherField)
    {
    }

    public function passes(string $field, mixed $value, array $data): bool
    {
        if ($value === null || $value === '') {
            return true;
        }

        return $value !== Arr::get($data, $this->otherField);
    }

    public function message(string $field): string
    {
        return 'Le champ ' . $field . ' ne doit pas être identique au champ ' . Validator::label($this->otherField) . '.';
    }
}
