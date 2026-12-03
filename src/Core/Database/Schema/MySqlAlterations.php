<?php

declare(strict_types=1);

namespace Core\Database\Schema;

/**
 * À utiliser dans MySqlSchemaBuilder : `use MySqlAlterations;`
 *
 * Prérequis : MySQL 8.0+ / MariaDB 10.5.2+ (RENAME COLUMN).
 *
 * ATTENTION : ->change() génère un MODIFY COLUMN, qui REDÉFINIT toute la
 * colonne. Répétez tous les attributs voulus (nullable, default, unsigned...),
 * sinon ils sont perdus.
 */
trait MySqlAlterations
{
    use AltersTables;

    public function hasColumn(string $table, string $column): bool
    {
        return $this->connection->selectOne(
            'SELECT COLUMN_NAME FROM information_schema.COLUMNS'
            . ' WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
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

        foreach ([...$blueprint->getIndexes(), ...$blueprint->getUniqueConstraints()] as $index) {
            if (($index['where'] ?? null) !== null) {
                throw new \LogicException('Partial indexes are not supported by MySQL/MariaDB.');
            }
        }

        foreach ($columns as $column) {
            $verb = $column->isChange() ? 'MODIFY COLUMN ' : 'ADD COLUMN ';
            $statements[] = $alter . $verb . $this->compileColumn($column);
        }

        $constraints = [
            ...$this->compileConstraints($table, $columns),
            ...$this->compileCompositeIndexes($blueprint->getIndexes()),
            ...$this->compileCompositeConstraints($blueprint->getUniqueConstraints()),
            ...$this->compileChecks($blueprint->getChecks()),
            ...$this->compileForeignKeys($table, $blueprint->getForeignKeys()),
        ];

        foreach ($constraints as $constraint) {
            $statements[] = $alter . 'ADD ' . $constraint;
        }

        return $statements;
    }

    public function requiresDefaultEvenIfEmpty(): bool
    {
        return false;
    }

    public function compileDropIndex(string $table, string $name): string
    {
        return 'ALTER TABLE ' . $this->wrap($table) . ' DROP INDEX ' . $this->wrap($name);
    }

    public function compileDropUnique(string $table, string $name): string
    {
        // Sous MySQL, une contrainte UNIQUE est un index.
        return $this->compileDropIndex($table, $name);
    }

    /**
     * MySQL conserve l'index créé automatiquement pour la FK : pensez à
     * ajouter dropIndex() si vous voulez aussi le supprimer.
     */
    public function compileDropForeign(string $table, string $name): string
    {
        return 'ALTER TABLE ' . $this->wrap($table) . ' DROP FOREIGN KEY ' . $this->wrap($name);
    }
    public function supportsUnsigned(): bool
    {
        return true;
    }

    public function getColumns(string $table): array
    {
        $columns = [];

        foreach ($this->connection->select(
            'SELECT COLUMN_NAME AS name, COLUMN_TYPE AS type, IS_NULLABLE AS nullable,'
            . ' COLUMN_DEFAULT AS dflt, COLUMN_KEY AS col_key'
            . ' FROM information_schema.COLUMNS'
            . ' WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION',
            [$table]
        ) as $row) {
            $columns[(string) $row['name']] = [
                'type' => (string) $row['type'],
                'nullable' => $row['nullable'] === 'YES',
                'default' => $row['dflt'] === null ? null : (string) $row['dflt'],
                'primary' => $row['col_key'] === 'PRI',
            ];
        }

        return $columns;
    }
}