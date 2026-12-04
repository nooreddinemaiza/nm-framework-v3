<?php

declare(strict_types=1);

namespace Core\Database\Grammar;

final class PostgresGrammar extends Grammar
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

        return implode('.', array_map(
            static fn (string $segment): string => '"' . str_replace('"', '""', $segment) . '"',
            explode('.', $identifier)
        ));
    }
}
