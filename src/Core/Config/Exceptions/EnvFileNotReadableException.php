<?php

declare(strict_types=1);

namespace Core\Config\Exceptions;

class EnvFileNotReadableException extends EnvironmentException
{
    public static function atPath(string $path): self
    {
        return new self("Le fichier {$path} n'est pas accessible en lecture");
    }
}
