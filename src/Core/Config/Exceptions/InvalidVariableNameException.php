<?php

declare(strict_types=1);

namespace Core\Config\Exceptions;

class InvalidVariableNameException extends EnvironmentException
{
    public static function forName(string $name, ?int $line = null): self
    {
        $suffix = $line !== null ? " à la ligne {$line}" : '';

        return new self("Nom de variable invalide{$suffix} : {$name}");
    }
}
