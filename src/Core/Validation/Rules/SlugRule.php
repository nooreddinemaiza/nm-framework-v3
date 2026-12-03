<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

/**
 * Slug d'URL : minuscules, chiffres et tirets simples, sans tiret au début ni à la fin
 * (ex. « mon-super-article-2026 »).
 */
final class SlugRule extends AbstractEachRule
{
    protected function check(mixed $value, array $data): bool
    {
        return preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', self::str($value)) === 1;
    }

    protected function text(string $field): string
    {
        return "Le champ {$field} doit être un slug valide (minuscules, chiffres et tirets, ex. mon-article-1)";
    }
}
