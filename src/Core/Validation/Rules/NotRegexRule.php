<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

/**
 * Inverse de 'regex' : la valeur ne doit PAS correspondre au motif.
 */
final class NotRegexRule extends AbstractEachRule
{
    public function __construct(private readonly string $pattern)
    {
    }

    protected function check(mixed $value, array $data): bool
    {
        return is_scalar($value) && preg_match($this->pattern, (string) $value) === 0;
    }

    protected function text(string $field): string
    {
        return "Le format du champ {$field} est invalide";
    }
}
