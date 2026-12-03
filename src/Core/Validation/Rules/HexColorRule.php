<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

/**
 * Couleur hexadécimale : #RGB, #RGBA, #RRGGBB ou #RRGGBBAA.
 */
final class HexColorRule extends AbstractEachRule
{
    protected function check(mixed $value, array $data): bool
    {
        return preg_match('/^#(?:[0-9a-fA-F]{3,4}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})$/D', self::str($value)) === 1;
    }

    protected function text(string $field): string
    {
        return "Le champ {$field} doit être une couleur hexadécimale valide (ex. #1a2b3c)";
    }
}
