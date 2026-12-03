<?php

declare(strict_types=1);

namespace Core\Database\Schema;

use InvalidArgumentException;

final class ViewDefinition
{
    public static function validateName(string $name): string
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*(?:\.[A-Za-z_][A-Za-z0-9_]*)?$/', $name)) {
            throw new InvalidArgumentException("Invalid view name: {$name}");
        }

        return $name;
    }

    public static function validateSelect(string $select): string
    {
        $select = trim($select);

        if ($select === '' || preg_match('/;|--|\/\*|\*\/|#[^\r\n]*/', $select)) {
            throw new InvalidArgumentException('A view definition must be one SELECT statement without comments.');
        }

        if (!preg_match('/^(?:WITH\b|SELECT\b)/i', $select)) {
            throw new InvalidArgumentException('A view definition must begin with SELECT or WITH.');
        }

        return $select;
    }
}
