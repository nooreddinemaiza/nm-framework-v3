<?php

declare(strict_types=1);

namespace Core\Config\Exceptions;

class EnvFileNotFoundException extends EnvironmentException
{
    public static function atPath(string $path): self
    {
        return new self("Le fichier {$path} n'existe pas");
    }
}
