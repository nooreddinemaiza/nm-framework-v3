<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

final class Base64Rule extends AbstractEachRule
{
    protected function check(mixed $value, array $data): bool
    {
        if (!is_string($value)) {
            return false;
        }

        $decoded = base64_decode($value, true);

        return $decoded !== false && base64_encode($decoded) === $value;
    }

    protected function text(string $field): string
    {
        return "Le champ {$field} doit être une chaîne base64 valide";
    }
}
