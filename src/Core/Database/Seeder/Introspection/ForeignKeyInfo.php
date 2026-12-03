<?php

declare(strict_types=1);

namespace Core\Database\Seeder\Introspection;

/**
 * Clé étrangère à une seule colonne (les clés composites ne sont pas gérées :
 * chaque colonne serait traitée isolément, ce qui n'a pas de sens).
 */
final class ForeignKeyInfo
{
    public function __construct(
        public readonly string $column,
        public readonly string $referencedTable,
        public readonly string $referencedColumn,
    ) {
    }
}
