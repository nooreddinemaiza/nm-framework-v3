<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

/**
 * Taille maximale d'un fichier, en Ko.
 */
final class MaxSizeRule extends AbstractFileRule
{
    public function __construct(private readonly int $maxSizeKb)
    {
    }

    protected function checkFile(mixed $file): bool
    {
        return (self::sizeInBytes($file) / 1024) <= $this->maxSizeKb;
    }

    public function message(string $field): string
    {
        return "Le champ {$field} ne doit pas dépasser {$this->maxSizeKb} Ko.";
    }
}
