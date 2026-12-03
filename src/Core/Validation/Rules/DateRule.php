<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

use DateTime;

final class DateRule extends AbstractEachRule
{
    public function __construct(private readonly string $format = 'Y-m-d')
    {
    }

    protected function check(mixed $value, array $data): bool
    {
        if (!is_scalar($value)) {
            return false;
        }

        $value = (string) $value;
        $date = DateTime::createFromFormat($this->format, $value);

        // Round-trip : si la date reformatée ne redonne pas exactement la même chaîne,
        // c'est qu'elle était mal formée ou "auto-corrigée" par DateTime (ex: 31 février).
        return $date !== false && $date->format($this->format) === $value;
    }

    protected function text(string $field): string
    {
        return "Le champ {$field} doit être une date valide (format {$this->format})";
    }
}
