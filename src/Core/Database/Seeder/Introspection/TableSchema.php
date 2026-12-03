<?php

declare(strict_types=1);

namespace Core\Database\Seeder\Introspection;

final class TableSchema
{
    /**
     * @param array<string, ColumnInfo> $columns Indexées par nom.
     * @param list<ForeignKeyInfo> $foreignKeys
     * @param list<list<string>> $uniqueSets Chaque entrée = un jeu de colonnes
     *        portant une contrainte UNIQUE (simple ou composite, PK incluse).
     */
    public function __construct(
        public readonly string $name,
        public readonly array $columns,
        public readonly array $foreignKeys,
        public readonly array $uniqueSets,
    ) {
    }

    public function column(string $name): ?ColumnInfo
    {
        return $this->columns[$name] ?? null;
    }

    public function foreignKeyFor(string $column): ?ForeignKeyInfo
    {
        foreach ($this->foreignKeys as $foreignKey) {
            if ($foreignKey->column === $column) {
                return $foreignKey;
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    public function primaryKey(): array
    {
        $names = [];

        foreach ($this->columns as $column) {
            if ($column->primary) {
                $names[] = $column->name;
            }
        }

        return $names;
    }

    public function autoIncrementColumn(): ?ColumnInfo
    {
        foreach ($this->columns as $column) {
            if ($column->autoIncrement) {
                return $column;
            }
        }

        return null;
    }

    /**
     * Clés étrangères pointant vers la table elle-même (ex : categories.parent_id).
     *
     * @return list<ForeignKeyInfo>
     */
    public function selfReferencingKeys(): array
    {
        return array_values(array_filter(
            $this->foreignKeys,
            fn (ForeignKeyInfo $foreignKey): bool => $foreignKey->referencedTable === $this->name
        ));
    }
}
