<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

/**
 * IBAN : structure + clé de contrôle (modulo 97). Espaces tolérés.
 * Ne vérifie pas la longueur propre à chaque pays.
 */
final class IbanRule extends AbstractEachRule
{
    protected function check(mixed $value, array $data): bool
    {
        $iban = strtoupper(preg_replace('/\s+/', '', self::str($value)) ?? '');

        if (preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/D', $iban) !== 1) {
            return false;
        }

        // On déplace les 4 premiers caractères à la fin, puis lettres -> 10..35.
        $rearranged = substr($iban, 4) . substr($iban, 0, 4);
        $remainder = 0;

        foreach (str_split($rearranged) as $char) {
            $number = ctype_alpha($char) ? (string) (ord($char) - 55) : $char;
            $remainder = (int) ($remainder . $number) % 97;
        }

        return $remainder === 1;
    }

    protected function text(string $field): string
    {
        return "Le champ {$field} doit être un IBAN valide";
    }
}
