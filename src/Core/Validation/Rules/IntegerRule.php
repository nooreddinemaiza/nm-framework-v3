<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

/**
 * Entier indépendant de la taille d'entier de la plateforme : rejette les zéros
 * non significatifs ("007") et les espaces, sans la limite de PHP_INT_MAX de
 * FILTER_VALIDATE_INT.
 */
final class IntegerRule extends AbstractEachRule
{
    protected function check(mixed $value, array $data): bool
    {
        if (is_int($value)) {
            return true;
        }

        if (!is_string($value) && !is_float($value)) {
            return false;
        }

        return preg_match('/^-?(0|[1-9]\d*)$/D', trim((string) $value)) === 1;
    }

    protected function text(string $field): string
    {
        return "Le champ {$field} doit être un entier";
    }
}
