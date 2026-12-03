<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

use Core\Support\Arr;
use Core\Validation\RuleInterface;

/**
 * 'password' => 'required|confirm:password_confirmation'
 */
final class ConfirmRule implements RuleInterface
{
    public function __construct(private readonly string $confirmationField)
    {
    }

    public function passes(string $field, mixed $value, array $data): bool
    {
        if ($value === null || $value === '') {
            return true;
        }

        return $value === Arr::get($data, $this->confirmationField);
    }

    public function message(string $field): string
    {
        return "La confirmation du champ {$field} est incorrecte.";
    }
}
