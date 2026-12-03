<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

final class NotInRule extends AbstractEachRule
{
    /**
     * @param list<string> $forbidden
     */
    public function __construct(private readonly array $forbidden)
    {
    }

    protected function check(mixed $value, array $data): bool
    {
        return !in_array(self::str($value), $this->forbidden, true);
    }

    protected function text(string $field): string
    {
        return "Le champ {$field} contient une valeur non autorisée";
    }
}
