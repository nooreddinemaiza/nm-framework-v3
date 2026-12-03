<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

final class ImageRule extends AbstractFileRule
{
    protected function checkFile(mixed $file): bool
    {
        return @getimagesize(self::path($file)) !== false;
    }

    public function message(string $field): string
    {
        return "Le champ {$field} doit être une image valide.";
    }
}
