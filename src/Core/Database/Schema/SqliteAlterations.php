<?php

declare(strict_types=1);

namespace Core\Database\Schema;

use LogicException;

/**
 * À utiliser dans SqliteSchemaBuilder : `use SqliteAlterations;`
 *
 * SQLite a un ALTER TABLE très limité. Supporté ici :
 *  - ajout de colonne (NOT NULL exige un DEFAULT, même sur table vide),
 *  - ajout de FK UNIQUEMENT via une nouvelle colonne (REFERENCES inline,
 *    la colonne doit alors être nullable),
 *  - DROP COLUMN (SQLite 3.35+) et RENAME COLUMN (3.25+),
 *  - index et UNIQUE via CREATE [UNIQUE] INDEX.
 *
 * Non supporté (LogicException explicite, rien n'est exécuté) :
 *  - ->change() : SQLite ne sait pas modifier une colonne existante,
 *  - dropForeign() et ajout d'une FK sur une colonne existante.
 *  Contournement pour change() : ajouter une nouvelle colonne, copier les
 *  données (UPDATE), supprimer l'ancienne, renommer la nouvelle.
 *
 * Limites natives : DEFAULT CURRENT_TIMESTAMP est refusé par ADD COLUMN, et
 * dropUnique() ne fonctionne que pour les UNIQUE créés via table() (index
 * nommés), pas pour ceux déclarés inline dans le CREATE TABLE d'origine.
 */
trait SqliteAlterations
{
    use AltersTables;

    public function hasColumn(string $table, string $column): bool
    {
        return $this->connection->selectOne(
            'SELECT name FROM pragma_table_info(?) WHERE name = ?',
            [$table, $column]
        ) !== null;
    }

    /**
     * @return list<string>
     */
    public function compileAlter(Blueprint $blueprint): array
    {
        $table = $blueprint->getTable();
        $columns = $blueprint->getColumns();
        $alter = 'ALTER TABLE ' . $this->wrap($table) . ' ';
        $statements = $this->compileCommands($blueprint);

        if ($blueprint->getChecks() !== []) {
            throw new LogicException('SQLite does not support adding table-level CHECK constraints with ALTER TABLE.');
        }

        /** @var array<string, ForeignKeyDefinition> $inlineForeignKeys */
        $inlineForeignKeys = [];
        foreach ($blueprint->getForeignKeys() as $foreignKey) {
            $inlineForeignKeys[$foreignKey->getColumn()] = $foreignKey;
        }

        foreach ($columns as $column) {
            if ($column->isChange()) {
                throw new LogicException(
                    "SQLite ne permet pas de modifier la colonne « {$table}.{$column->name} » (change()). "
                    . "Ajoutez une nouvelle colonne, copiez les données, supprimez l'ancienne puis renommez."
                );
            }

            $sql = $alter . 'ADD COLUMN ' . $this->compileColumn($column);

            if (isset($inlineForeignKeys[$column->name])) {
                $sql .= $this->compileInlineReference($inlineForeignKeys[$column->name]);
                unset($inlineForeignKeys[$column->name]);
            }

            $statements[] = $sql;
        }

        if ($inlineForeignKeys !== []) {
            $names = implode(', ', array_keys($inlineForeignKeys));

            throw new LogicException(
                "SQLite ne permet d'ajouter une clé étrangère que sur une colonne créée dans le même table() "
                . "(colonnes concernées : {$names})."
            );
        }

        foreach ($columns as $column) {
            if ($column->isUnique()) {
                $name = $column->getUniqueName() ?? $table . '_' . $column->name . '_unique';
                $statements[] = 'CREATE UNIQUE INDEX ' . $this->wrap($name)
                    . ' ON ' . $this->wrap($table) . ' (' . $this->wrap($column->name) . ')';
            }
        }

        foreach ($blueprint->getUniqueConstraints() as $constraint) {
            if (($constraint['where'] ?? null) !== null) {
                continue;
            }
            $statements[] = 'CREATE UNIQUE INDEX ' . $this->wrap($constraint['name'])
                . ' ON ' . $this->wrap($table) . ' ('
                . implode(', ', array_map(fn(string $c): string => $this->wrap($c), $constraint['columns']))
                . ')';
        }

        array_push($statements, ...$this->compileIndexStatements($blueprint));

        return $statements;
    }

    public function compileInlineReference(ForeignKeyDefinition $foreignKey): string
    {
        $sql = ' REFERENCES ' . $this->wrap($foreignKey->getReferencedTable())
            . ' (' . $this->wrap($foreignKey->getReferencedColumn()) . ')';

        if ($foreignKey->getOnDelete() !== null) {
            $sql .= ' ON DELETE ' . $foreignKey->getOnDelete();
        }

        if ($foreignKey->getOnUpdate() !== null) {
            $sql .= ' ON UPDATE ' . $foreignKey->getOnUpdate();
        }

        return $sql;
    }

    public function requiresDefaultEvenIfEmpty(): bool
    {
        return true;
    }

    public function compileDropIndex(string $table, string $name): string
    {
        return 'DROP INDEX ' . $this->wrap($name);
    }

    public function compileDropUnique(string $table, string $name): string
    {
        return 'DROP INDEX ' . $this->wrap($name);
    }

    public function compileDropForeign(string $table, string $name): string
    {
        throw new LogicException(
            "SQLite ne permet pas de supprimer une clé étrangère (« {$name} ») sans recréer la table."
        );
    }
    public function supportsUnsigned(): bool
    {
        return false;
    }

    public function getColumns(string $table): array
    {
        $columns = [];

        foreach ($this->connection->select(
            'SELECT name, type, "notnull" AS is_notnull, dflt_value, pk FROM pragma_table_info(?)',
            [$table]
        ) as $row) {
            $columns[(string) $row['name']] = [
                'type' => (string) $row['type'],
                'nullable' => (int) $row['is_notnull'] === 0,
                'default' => $row['dflt_value'] === null ? null : (string) $row['dflt_value'],
                'primary' => (int) $row['pk'] > 0,
            ];
        }

        return $columns;
    }
}