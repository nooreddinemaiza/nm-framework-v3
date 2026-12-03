<?php

declare(strict_types=1);

namespace Core\Database\Schema;

use Closure;
use Core\Database\Connection;

/**
 * NOTE DE TRANSPARENCE : contrairement à SqliteSchemaBuilder (testé contre une
 * vraie base SQLite en mémoire), cette classe n'a pas pu être vérifiée contre un
 * vrai serveur PostgreSQL dans cet environnement (le serveur ne reste pas actif
 * dans ce bac à sable). La syntaxe DDL générée suit la référence officielle
 * PostgreSQL (SERIAL/BIGSERIAL pour l'auto-incrément, BOOLEAN natif), mais mérite
 * un test contre un vrai serveur avant un usage en production.
 *
 * NOTE (mise à jour) : la version précédente de cette classe ignorait
 * complètement ColumnDefinition::unique()/index() et
 * Blueprint::uniqueCombo() — seules les colonnes elles-mêmes étaient
 * compilées. C'est corrigé ici : les contraintes UNIQUE et les clés
 * étrangères sont désormais inlinées dans le CREATE TABLE, et les index
 * simples (non-uniques) sont émis via des CREATE INDEX séparés, PostgreSQL
 * n'acceptant pas d'index non-unique inline dans un CREATE TABLE.
 */
final class PostgresSchemaBuilder implements RawSchemaBuilderInterface
{
    use PostgresAlterations;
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
            'SELECT table_name FROM information_schema.views WHERE table_schema = current_schema() AND table_name = ?',
            [ViewDefinition::validateName($name)]
        );
        return $row !== null;
    }

    public function hasTable(string $table): bool
    {
        $row = $this->connection->selectOne(
            "SELECT table_name FROM information_schema.tables WHERE table_schema = 'public' AND table_name = ?",
            [$table]
        );

        return $row !== null;
    }
    public function dropAllTables(): void
    {
        $tables = $this->getAllTableNames();

        // CASCADE supprime aussi les objets dépendants (FK d'autres tables,
        // vues...) : pas besoin de trier les tables par dépendances.
        foreach ($tables as $table) {
            $this->connection->statement('DROP TABLE IF EXISTS ' . $this->wrap($table) . ' CASCADE');
        }
    }

    public function truncateAllTables(): void
    {
        $tables = $this->getAllTableNames();

        if ($tables === []) {
            return;
        }

        // Un seul TRUNCATE multi-tables : Postgres gère alors les dépendances
        // de clé étrangère entre elles sans besoin d'ordonnancement manuel.
        $identifiers = implode(', ', array_map(fn(string $t): string => $this->wrap($t), $tables));

        $this->connection->statement('TRUNCATE TABLE ' . $identifiers . ' RESTART IDENTITY CASCADE');
    }

    /**
     * @return list<string>
     */
    private function getAllTableNames(): array
    {
        $rows = $this->connection->select(
            "SELECT table_name FROM information_schema.tables WHERE table_schema = 'public' AND table_type = 'BASE TABLE'"
        );

        return array_column($rows, 'table_name');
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
     * PostgreSQL n'autorise pas un index non-unique dans la clause d'un
     * CREATE TABLE : il faut un CREATE INDEX séparé après coup.
     *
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
            if (!$column->isGeneratedStored()) {
                throw new \LogicException('PostgreSQL generated columns require STORED; pass generatedAs($expression, true).');
            }
            $sql .= ' GENERATED ALWAYS AS (' . $column->getGeneratedExpression() . ') STORED';
        }

        // SERIAL/BIGSERIAL impliquent déjà NOT NULL : ne pas dupliquer la contrainte.
        if (!$column->autoIncrement) {
            $sql .= $column->isNullable() ? ' NULL' : ' NOT NULL';
        }

        if ($column->primary) {
            $sql .= ' PRIMARY KEY';
        }

        if ($column->hasDefault()) {
            $sql .= ' DEFAULT ' . $this->formatDefault($column->getDefault());
        } elseif ($column->isUseCurrent()) {
            $sql .= ' DEFAULT CURRENT_TIMESTAMP';
        }

        // Pas de type ENUM natif portable ici (CREATE TYPE serait spécifique à
        // Postgres et rendrait les migrations non rejouables simplement) :
        // VARCHAR + CHECK IN (...) donne un résultat équivalent.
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
        if ($column->autoIncrement) {
            // Pseudo-type Postgres : crée automatiquement une séquence +
            // NOT NULL DEFAULT nextval(...). Pas d'équivalent direct à AUTO_INCREMENT.
            return 'BIGSERIAL';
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
            is_bool($value) => $value ? 'TRUE' : 'FALSE',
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