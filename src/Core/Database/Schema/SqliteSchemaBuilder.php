<?php

declare(strict_types=1);

namespace Core\Database\Schema;

use Closure;
use Core\Database\Connection;

/**
 * NOTE (mise à jour) : la version précédente ignorait
 * ColumnDefinition::unique()/index() et Blueprint::uniqueCombo() — seules les
 * colonnes brutes étaient compilées, sans aucune contrainte. C'est corrigé
 * ici : UNIQUE, clés composites et clés étrangères sont inlinées dans le
 * CREATE TABLE (SQLite les supporte nativement dans la clause de définition
 * de table), et les index simples (non-uniques) sont émis via des
 * CREATE INDEX séparés comme l'exige SQLite.
 *
 * Rappel important : SQLite n'applique les contraintes FOREIGN KEY que si
 * `PRAGMA foreign_keys = ON` a été exécuté sur la connexion — ce n'est pas le
 * rôle de ce SchemaBuilder de le faire, cela doit être configuré au niveau de
 * la Connection elle-même.
 */
final class SqliteSchemaBuilder implements RawSchemaBuilderInterface
{
    use SqliteAlterations;
    public function __construct(private readonly Connection $connection)
    {
    }

    public function create(string $table, Closure $callback): void
    {
        $blueprint = new Blueprint($table);
        $callback($blueprint);

        $this->connection->statement($this->compileCreate($blueprint));

        foreach ($this->compileIndexStatements($blueprint) as $statement) {
            $this->connection->statement($statement);
        }
    }

    public function drop(string $table): void
    {
        $this->connection->statement('DROP TABLE ' . $this->wrap($table));
    }

    public function dropIfExists(string $table): void
    {
        $this->connection->statement('DROP TABLE IF EXISTS ' . $this->wrap($table));
    }

    public function createView(string $name, string $select): void
    {
        $this->connection->statement(
            'CREATE VIEW ' . $this->wrap(ViewDefinition::validateName($name))
            . ' AS ' . ViewDefinition::validateSelect($select)
        );
    }

    public function dropView(string $name): void
    {
        $this->connection->statement('DROP VIEW ' . $this->wrap(ViewDefinition::validateName($name)));
    }

    /** @param string|list<string> $sql */
    public function raw(string|array $sql): void
    {
        $statements = [];
        foreach (is_array($sql) ? $sql : [$sql] as $statement) {
            if (!is_string($statement) || trim($statement) === '') {
                throw new \InvalidArgumentException('Each raw migration statement must be a non-empty string.');
            }
            $statements[] = trim($statement);
        }
        foreach ($statements as $statement) {
            $this->connection->statement($statement);
        }
    }

    public function viewExists(string $name): bool
    {
        $row = $this->connection->selectOne(
            "SELECT name FROM sqlite_master WHERE type = 'view' AND name = ?",
            [ViewDefinition::validateName($name)]
        );
        return $row !== null;
    }

    public function hasTable(string $table): bool
    {
        $row = $this->connection->selectOne(
            "SELECT name FROM sqlite_master WHERE type = 'table' AND name = ?",
            [$table]
        );

        return $row !== null;
    }
    public function dropAllTables(): void
    {
        $tables = $this->getAllTableNames();

        if ($tables === []) {
            return;
        }

        // Comme rappelé plus haut, les FK ne sont contraignantes que si le
        // pragma est ON sur la connexion : on le désactive le temps du DROP
        // pour ne pas avoir à trier les tables par dépendances.
        $this->connection->statement('PRAGMA foreign_keys = OFF');

        try {
            foreach ($tables as $table) {
                $this->connection->statement('DROP TABLE ' . $this->wrap($table));
            }
        } finally {
            $this->connection->statement('PRAGMA foreign_keys = ON');
        }
    }

    public function truncateAllTables(): void
    {
        // SQLite n'a pas d'instruction TRUNCATE : DELETE FROM vide la table,
        // et on nettoie la séquence AUTOINCREMENT associée (si la table
        // sqlite_sequence existe — elle n'est créée que si au moins une
        // colonne AUTOINCREMENT a été utilisée dans la base).
        $tables = $this->getAllTableNames();

        if ($tables === []) {
            return;
        }

        $hasSequenceTable = $this->connection->selectOne(
            "SELECT name FROM sqlite_master WHERE type = 'table' AND name = 'sqlite_sequence'"
        ) !== null;

        $this->connection->statement('PRAGMA foreign_keys = OFF');

        try {
            foreach ($tables as $table) {
                $this->connection->statement('DELETE FROM ' . $this->wrap($table));

                if ($hasSequenceTable) {
                    $this->connection->statement('DELETE FROM sqlite_sequence WHERE name = ?', [$table]);
                }
            }
        } finally {
            $this->connection->statement('PRAGMA foreign_keys = ON');
        }
    }

    /**
     * @return list<string>
     */
    private function getAllTableNames(): array
    {
        $rows = $this->connection->select(
            "SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'"
        );

        return array_column($rows, 'name');
    }
    private function compileCreate(Blueprint $blueprint): string
    {
        $table = $blueprint->getTable();
        $columns = $blueprint->getColumns();

        $definitions = array_map(
            fn(ColumnDefinition $column): string => $this->compileColumn($column),
            $columns
        );

        $uniqueConstraints = $this->compileUniqueConstraints($table, $columns);
        $composite = $this->compileCompositeConstraints($blueprint->getUniqueConstraints());
        $checks = $this->compileChecks($blueprint->getChecks());
        $foreignKeys = $this->compileForeignKeys($table, $blueprint->getForeignKeys());

        $body = implode(', ', [...$definitions, ...$uniqueConstraints, ...$composite, ...$checks, ...$foreignKeys]);

        return 'CREATE TABLE ' . $this->wrap($table) . ' (' . $body . ')';
    }

    /**
     * @return list<string>
     */
    private function compileIndexStatements(Blueprint $blueprint): array
    {
        $table = $blueprint->getTable();
        $statements = [];

        foreach ($blueprint->getColumns() as $column) {
            if (!$column->isIndexed()) {
                continue;
            }

            $indexName = $column->getIndexName() ?? $table . '_' . $column->name . '_index';
            $statements[] = 'CREATE INDEX ' . $this->wrap($indexName)
                . ' ON ' . $this->wrap($table) . ' (' . $this->wrap($column->name) . ')';
        }

        foreach ($blueprint->getIndexes() as $index) {
            $statements[] = 'CREATE INDEX ' . $this->wrap($index['name'])
                . ' ON ' . $this->wrap($table) . ' ('
                . implode(', ', array_map(fn(string $column): string => $this->wrap($column), $index['columns']))
                . ')' . (($index['where'] ?? null) !== null ? ' WHERE ' . $index['where'] : '');
        }

        foreach ($blueprint->getUniqueConstraints() as $constraint) {
            if (($constraint['where'] ?? null) === null) {
                continue;
            }
            $statements[] = 'CREATE UNIQUE INDEX ' . $this->wrap($constraint['name'])
                . ' ON ' . $this->wrap($table) . ' ('
                . implode(', ', array_map(fn(string $column): string => $this->wrap($column), $constraint['columns']))
                . ') WHERE ' . $constraint['where'];
        }

        return $statements;
    }

    /**
     * @param list<ColumnDefinition> $columns
     * @return list<string>
     */
    private function compileUniqueConstraints(string $table, array $columns): array
    {
        $constraints = [];

        foreach ($columns as $column) {
            if (!$column->isUnique()) {
                continue;
            }

            $constraintName = $column->getUniqueName() ?? $table . '_' . $column->name . '_unique';
            $constraints[] = 'CONSTRAINT ' . $this->wrap($constraintName)
                . ' UNIQUE (' . $this->wrap($column->name) . ')';
        }

        return $constraints;
    }

    /**
     * @param list<array{columns: list<string>, name: string, where?: string}> $constraints
     * @return list<string>
     */
    private function compileCompositeConstraints(array $constraints): array
    {
        $result = [];
        foreach ($constraints as $constraint) {
            if (($constraint['where'] ?? null) !== null) {
                continue;
            }
            $result[] = 'CONSTRAINT ' . $this->wrap($constraint['name'])
                . ' UNIQUE (' . implode(', ', array_map(fn(string $c): string => $this->wrap($c), $constraint['columns'])) . ')';
        }
        return $result;
    }

    /** @param list<array{name: string, expression: string}> $checks */
    private function compileChecks(array $checks): array
    {
        return array_map(
            fn(array $check): string => 'CONSTRAINT ' . $this->wrap($check['name'])
                . ' CHECK (' . $check['expression'] . ')',
            $checks
        );
    }

    /**
     * @param list<ForeignKeyDefinition> $foreignKeys
     * @return list<string>
     */
    private function compileForeignKeys(string $table, array $foreignKeys): array
    {
        return array_map(function (ForeignKeyDefinition $foreignKey) use ($table): string {
            $sql = 'CONSTRAINT ' . $this->wrap($foreignKey->getConstraintName($table))
                . ' FOREIGN KEY (' . $this->wrap($foreignKey->getColumn()) . ')'
                . ' REFERENCES ' . $this->wrap($foreignKey->getReferencedTable())
                . ' (' . $this->wrap($foreignKey->getReferencedColumn()) . ')';

            if ($foreignKey->getOnDelete() !== null) {
                $sql .= ' ON DELETE ' . $foreignKey->getOnDelete();
            }

            if ($foreignKey->getOnUpdate() !== null) {
                $sql .= ' ON UPDATE ' . $foreignKey->getOnUpdate();
            }

            return $sql;
        }, $foreignKeys);
    }

    private function compileColumn(ColumnDefinition $column): string
    {
        $sql = $this->wrap($column->name) . ' ' . $this->mapType($column);

        if ($column->getGeneratedExpression() !== null) {
            if ($column->hasDefault() || $column->isUseCurrent() || $column->autoIncrement || $column->primary) {
                throw new \LogicException('Generated columns cannot have a default, auto-increment, or primary-key option.');
            }
            $sql .= ' GENERATED ALWAYS AS (' . $column->getGeneratedExpression() . ') '
                . ($column->isGeneratedStored() ? 'STORED' : 'VIRTUAL');
        }

        if ($column->primary && $column->autoIncrement) {
            $sql .= ' PRIMARY KEY AUTOINCREMENT';
        } elseif ($column->primary) {
            $sql .= ' PRIMARY KEY';
        }

        $sql .= $column->isNullable() ? ' NULL' : ' NOT NULL';

        if ($column->hasDefault()) {
            $sql .= ' DEFAULT ' . $this->formatDefault($column->getDefault());
        } elseif ($column->isUseCurrent()) {
            $sql .= ' DEFAULT CURRENT_TIMESTAMP';
        }

        // Pas de type ENUM natif en SQLite (typage dynamique) : VARCHAR +
        // CHECK IN (...) reproduit la même contrainte fonctionnelle.
        if ($column->type === 'enum') {
            $sql .= ' CHECK (' . $this->wrap($column->name) . ' IN (' . $this->formatEnumValues($column->getEnumValues()) . '))';
        }

        if ($column->getCheck() !== null) {
            $sql .= ' CHECK (' . $column->getCheck() . ')';
        }

        return $sql;
    }

    private function mapType(ColumnDefinition $column): string
    {
        // AUTOINCREMENT exige impérativement le type INTEGER en SQLite, quel que soit
        // le type logique déclaré ; sinon on garde le type tel quel (varchar(n), text...).
        if ($column->autoIncrement) {
            return 'INTEGER';
        }

        if ($column->type === 'enum') {
            return 'VARCHAR(255)';
        }
        if ($column->type === 'mediumtext') {
            return 'TEXT';
        }

        return strtoupper($column->type);
    }

    /**
     * @param list<string> $values
     */
    private function formatEnumValues(array $values): string
    {
        return implode(', ', array_map(fn(string $value): string => $this->quoteString($value), $values));
    }

    private function formatDefault(mixed $value): string
    {
        return match (true) {
            $value === null => 'NULL',
            is_bool($value) => $value ? '1' : '0',
            is_int($value) || is_float($value) => (string) $value,
            default => $this->quoteString((string) $value),
        };
    }

    private function quoteString(string $value): string
    {
        return "'" . str_replace("'", "''", $value) . "'";
    }

    private function wrap(string $identifier): string
    {
        return '"' . str_replace('"', '""', $identifier) . '"';
    }
}