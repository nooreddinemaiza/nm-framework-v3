<?php

declare(strict_types=1);

namespace Core\Config\Parsing;

use Core\Config\Contracts\EnvValueParserInterface;

final class EnvValueParser implements EnvValueParserInterface
{
    public function isComment(string $line): bool
    {
        $line = trim($line);

        return $line === '' || str_starts_with($line, '#');
    }

    public function parseLine(string $line): ?array
    {
        $line = trim($line);

        if (!str_contains($line, '=')) {
            return null;
        }

        [$name, $rawValue] = explode('=', $line, 2);

        return [
            'name' => trim($name),
            'value' => $this->parseValue(trim($rawValue)),
        ];
    }

    public function isValidVariableName(string $name): bool
    {
        return preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $name) === 1;
    }

    /**
     * Supprime les guillemets et gère l'échappement / les commentaires inline.
     */
    private function parseValue(string $value): string
    {
        if (preg_match('/^"(.*)"$/', $value, $matches) === 1) {
            return stripcslashes($matches[1]);
        }

        if (preg_match("/^'(.*)'$/", $value, $matches) === 1) {
            return $matches[1];
        }

        $commentPos = strpos($value, '#');
        if ($commentPos !== false) {
            $value = trim(substr($value, 0, $commentPos));
        }

        return $value;
    }
}
