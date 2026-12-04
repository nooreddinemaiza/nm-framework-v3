<?php

declare(strict_types=1);

namespace Core\Database\Grammar;

final class SqliteGrammar extends Grammar
{
    public function wrapIdentifier(string $identifier): string
    {
        if ($identifier === '*') {
            return '*';
        }

        $aliasedIdentifier = $this->wrapAliasedIdentifier($identifier);
        if ($aliasedIdentifier !== null) {
            return $aliasedIdentifier;
        }

        if (preg_match('/[\s()+\-*\/%]/', trim($identifier))) {
            return $identifier;
        }

        return implode('.', array_map(
            static fn (string $segment): string => '"' . str_replace('"', '""', $segment) . '"',
            explode('.', $identifier)
        ));
    }

    protected function randomOrderExpression(): string
    {
        return 'RANDOM()';
    }
}
