<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

final class NoHtmlRule extends AbstractEachRule
{
    protected function check(mixed $value, array $data): bool
    {
        $text = self::str($value);

        return $text === strip_tags($text);
    }

    protected function text(string $field): string
    {
        return "Le champ {$field} ne doit pas contenir de HTML";
    }
}
