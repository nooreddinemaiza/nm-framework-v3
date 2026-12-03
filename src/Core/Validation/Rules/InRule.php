<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

/**
 * Comparaison stricte (pas de type juggling) sur la représentation texte de la valeur.
 */
final class InRule extends AbstractEachRule
{
    /**
     * @param list<string> $allowed
     */
    public function __construct(private readonly array $allowed)
    {
    }

    protected function check(mixed $value, array $data): bool
    {
        return in_array(self::str($value), $this->allowed, true);
    }

    protected function text(string $field): string
    {
        return "Le champ {$field} doit être l'une des valeurs suivantes : " . implode(', ', $this->allowed);
    }
}
