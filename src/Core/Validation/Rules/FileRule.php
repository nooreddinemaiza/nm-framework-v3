<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

final class FileRule extends AbstractFileRule
{
    protected function checkFile(mixed $file): bool
    {
        return true;
    }

    public function message(string $field): string
    {
        return "Le champ {$field} doit être un fichier valide.";
    }
}
