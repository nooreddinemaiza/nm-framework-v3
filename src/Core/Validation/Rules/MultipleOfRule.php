<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

final class MultipleOfRule extends AbstractEachRule
{
    public function __construct(private readonly int|float $divisor)
    {
    }

    protected function check(mixed $value, array $data): bool
    {
        if (!is_numeric($value) || (float) $this->divisor === 0.0) {
            return false;
        }

        $divisor = abs((float) $this->divisor);
        $remainder = abs(fmod((float) $value, $divisor));

        // Tolérance epsilon pour la précision flottante : fmod(0.3, 0.1) vaut ~0.0999…
        // (et non ~0), le reste peut donc être proche de 0 OU proche du diviseur.
        return $remainder < 1e-9 || abs($remainder - $divisor) < 1e-9;
    }

    protected function text(string $field): string
    {
        return "Le champ {$field} doit être un multiple de {$this->divisor}";
    }
}
