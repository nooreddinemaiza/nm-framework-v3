<?php

declare(strict_types=1);

namespace Core\Database\Schema;

use Closure;
use Core\Database\Connection;

/**
 * NOTE DE TRANSPARENCE : contrairement à SqliteSchemaBuilder (testé contre une
 * vraie base SQLite en mémoire), cette classe n'a pas pu être vérifiée contre un
 * vrai serveur MySQL/MariaDB dans cet environnement (le serveur ne reste pas actif
 * dans ce bac à sable). La syntaxe DDL générée suit la référence officielle MySQL
 * (ordre des clauses de colonne, AUTO_INCREMENT, ENGINE=InnoDB), mais mérite un
 * test contre un vrai serveur avant un usage en production.
 */
final class MySqlSchemaBuilder implements RawSchemaBuilderInterface
{
    use MySqlAlterations;
    public function __construct(private readonly Connection $connection)
    {
    }

    public function create(string $table, Closure $callback): void
    {
        $blueprint = new Blueprint($table);
        $callback($blueprint);
        foreach ([...$blueprint->getIndexes(), ...$blueprint->getUniqueConstraints()] as $index) {
            if (($index['where'] ?? null) !== null) {
                throw new \LogicException('Partial indexes are not supported by MySQL/MariaDB.');
            }
        }

        $this->connection->statement($this->compileCreate($blueprint));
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
            'SELECT TABLE_NAME FROM information_schema.VIEWS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            [ViewDefinition::validateName($name)]
        );
        return $row !== null;
    }

    public function hasTable(string $table): bool
    {
        $row = $this->connection->selectOne(
            'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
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

        // Désactivation temporaire : évite d'avoir à trier les tables par
        // dépendances de clé étrangère avant de les DROP.
        $this->connection->statement('SET FOREIGN_KEY_CHECKS = 0');

        try {
            foreach ($tables as $table) {
                $this->connection->statement('DROP TABLE ' . $this->wrap($table));
            }
        } finally {
            $this->connection->statement('SET FOREIGN_KEY_CHECKS = 1');
        }
    }

    public function truncateAllTables(): void
    {
        $tables = $this->getAllTableNames();

        if ($tables === []) {
            return;
        }

        $this->connection->statement('SET FOREIGN_KEY_CHECKS = 0');

        try {
            foreach ($tables as $table) {
                // TRUNCATE (contrairement à DELETE) réinitialise aussi AUTO_INCREMENT.
                $this->connection->statement('TRUNCATE TABLE ' . $this->wrap($table));
            }
        } finally {
            $this->connection->statement('SET FOREIGN_KEY_CHECKS = 1');
        }
    }

    /**
     * @return list<string>
     */
    private function getAllTableNames(): array
    {
        $rows = $this->connection->select(
            'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = ?',
            ['BASE TABLE']
        );

        return array_column($rows, 'TABLE_NAME');
    }
    private function compileCreate(Blueprint $blueprint): string
    {
        $columns = $blueprint->getColumns();

        $definitions = array_map(
            fn(ColumnDefinition $column): string => $this->compileColumn($column),
            $columns
        );

        // UNIQUE/INDEX déclarés séparément en fin de DDL : plus lisible que de les
        // inliner colonne par colonne, et évite les collisions de noms de contrainte.
        $constraints = $this->compileConstraints($blueprint->getTable(), $columns);
        $indexes = $this->compileCompositeIndexes($blueprint->getIndexes());
        $composite = $this->compileCompositeConstraints($blueprint->getUniqueConstraints());
        $checks = $this->compileChecks($blueprint->getChecks());
        $foreignKeys = $this->compileForeignKeys($blueprint->getTable(), $blueprint->getForeignKeys());

        $body = implode(', ', [...$definitions, ...$constraints, ...$indexes, ...$composite, ...$checks, ...$foreignKeys]);

        return 'CREATE TABLE ' . $this->wrap($blueprint->getTable())
            . ' (' . $body . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';
    }

    /**
     * @param list<array{columns: list<string>, name: string, where?: string}> $constraints
     * @return list<string>
     */
    private function compileCompositeConstraints(array $constraints): array
    {
        return array_map(
            fn(array $constraint): string => 'UNIQUE KEY ' . $this->wrap($constraint['name'])
                . ' (' . implode(', ', array_map(fn(string $c): string => $this->wrap($c), $constraint['columns'])) . ')',
            $constraints
        );
    }

    /**
     * @param list<array{columns: list<string>, name: string, where?: string}> $indexes
     * @return list<string>
     */
    private function compileCompositeIndexes(array $indexes): array
    {
        return array_map(
            fn(array $index): string => 'KEY ' . $this->wrap($index['name'])
                . ' (' . implode(', ', array_map(fn(string $c): string => $this->wrap($c), $index['columns'])) . ')',
            $indexes
        );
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

    /**
     * Ordre des clauses conforme à la référence MySQL :
     * col_name data_type [UNSIGNED] [NOT NULL|NULL] [DEFAULT val] [AUTO_INCREMENT] [PRIMARY KEY] [COMMENT '...'].
     */
    private function compileColumn(ColumnDefinition $column): string
    {
        $sql = $this->wrap($column->name) . ' ' . $this->mapType($column);

        $generated = $column->getGeneratedExpression() !== null;
        if ($column->isUnsigned()) {
            $sql .= ' UNSIGNED';
        }

        if ($generated) {
            if ($column->hasDefault() || $column->isUseCurrent() || $column->autoIncrement || $column->primary) {
                throw new \LogicException('Generated columns cannot have a default, auto-increment, or primary-key option.');
            }
            $sql .= ' GENERATED ALWAYS AS (' . $column->getGeneratedExpression() . ') '
                . ($column->isGeneratedStored() ? 'STORED' : 'VIRTUAL');
        } else {
            $sql .= $column->isNullable() ? ' NULL' : ' NOT NULL';
        }

        if ($column->hasDefault()) {
            $sql .= ' DEFAULT ' . $this->formatDefault($column->getDefault());
        } elseif ($column->isUseCurrent()) {
            $sql .= ' DEFAULT CURRENT_TIMESTAMP';

            if ($column->isUseCurrentOnUpdate()) {
                $sql .= ' ON UPDATE CURRENT_TIMESTAMP';
            }
        }

        if ($column->autoIncrement) {
            $sql .= ' AUTO_INCREMENT';
        }

        if ($column->primary) {
            $sql .= ' PRIMARY KEY';
        }

        if ($column->getComment() !== null) {
            $sql .= ' COMMENT ' . $this->quoteString($column->getComment());
        }

        if ($column->getCheck() !== null) {
            $sql .= ' CHECK (' . $column->getCheck() . ')';
        }

        return $sql;
    }

    /**
     * @param list<ColumnDefinition> $columns
     * @return list<string>
     */
    private function compileConstraints(string $table, array $columns): array
    {
        $constraints = [];

        foreach ($columns as $column) {
            $name = $this->wrap($column->name);

            if ($column->isUnique()) {
                $constraintName = $column->getUniqueName() ?? $table . '_' . $column->name . '_unique';
                $constraints[] = 'UNIQUE KEY ' . $this->wrap($constraintName) . ' (' . $name . ')';
            }

            if ($column->isIndexed()) {
                $indexName = $column->getIndexName() ?? $table . '_' . $column->name . '_index';
                $constraints[] = 'KEY ' . $this->wrap($indexName) . ' (' . $name . ')';
            }
        }

        return $constraints;
    }

    private function mapType(ColumnDefinition $column): string
    {
        // AUTO_INCREMENT exige un type entier ; BIGINT couvre le cas général sans
        // risquer un dépassement prématuré (contrairement à INT).
        if ($column->autoIncrement) {
            return 'BIGINT';
        }

        if ($column->type === 'bigint') {
            return 'BIGINT';
        }

        if ($column->type === 'datetime') {
            return 'DATETIME';
        }

        if ($column->type === 'mediumtext') {
            return 'MEDIUMTEXT';
        }

        // ENUM natif MySQL : ENUM('admin', 'moderator', 'member'). Les valeurs
        // viennent de Blueprint::enum(), jamais d'une string type() brute.
        if ($column->type === 'enum') {
            return 'ENUM(' . $this->formatEnumValues($column->getEnumValues()) . ')';
        }

        // MySQL accepte BOOLEAN comme synonyme natif de TINYINT(1), pas de conversion nécessaire.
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
        return '`' . str_replace('`', '``', $identifier) . '`';
    }
}