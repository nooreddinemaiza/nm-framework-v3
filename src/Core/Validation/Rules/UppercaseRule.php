<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

final class UppercaseRule extends AbstractEachRule
{
    protected function check(mixed $value, array $data): bool
    {
        $text = self::str($value);

        return $text === mb_strtoupper($text);
    }

    protected function text(string $field): string
    {
        return "Le champ {$field} doit être en majuscules";
    }
}
