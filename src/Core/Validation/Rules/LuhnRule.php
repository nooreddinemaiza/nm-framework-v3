<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

/**
 * Numéro valide selon l'algorithme de Luhn (carte bancaire, IMEI…).
 * Les espaces et tirets de présentation sont tolérés. 12 à 19 chiffres.
 *
 * Ne contrôle que la cohérence du numéro, pas son existence ni sa solvabilité.
 */
final class LuhnRule extends AbstractEachRule
{
    protected function check(mixed $value, array $data): bool
    {
        $digits = preg_replace('/[\s-]/', '', self::str($value)) ?? '';

        if (preg_match('/^\d{12,19}$/D', $digits) !== 1) {
            return false;
        }

        $sum = 0;
        $double = false;

        for ($i = strlen($digits) - 1; $i >= 0; $i--) {
            $digit = (int) $digits[$i];

            if ($double) {
                $digit *= 2;
                if ($digit > 9) {
                    $digit -= 9;
                }
            }

            $sum += $digit;
            $double = !$double;
        }

        return $sum % 10 === 0;
    }

    protected function text(string $field): string
    {
        return "Le champ {$field} n'est pas un numéro valide";
    }
}
