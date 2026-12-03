<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

/**
 * Nom de domaine (ex. « exemple.ma », « api.exemple.com ») : au moins un point,
 * sans schéma ni chemin.
 */
final class DomainRule extends AbstractEachRule
{
    protected function check(mixed $value, array $data): bool
    {
        return is_string($value)
            && str_contains($value, '.')
            && filter_var($value, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false;
    }

    protected function text(string $field): string
    {
        return "Le champ {$field} doit être un nom de domaine valide";
    }
}
