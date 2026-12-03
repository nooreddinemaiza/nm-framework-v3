<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

/**
 * Exactement $length chiffres (zéros initiaux conservés, contrairement à 'integer').
 */
final class DigitsRule extends AbstractEachRule
{
    public function __construct(private readonly int $length)
    {
    }

    protected function check(mixed $value, array $data): bool
    {
        $text = self::str($value);

        return preg_match('/^\d+$/D', $text) === 1 && strlen($text) === $this->length;
    }

    protected function text(string $field): string
    {
        return "Le champ {$field} doit contenir exactement {$this->length} chiffres";
    }
}
