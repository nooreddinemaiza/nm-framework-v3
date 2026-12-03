<?php

declare(strict_types=1);

namespace Core\Database\Seeder\Introspection;

use Core\Database\Connection;
use Core\Database\Seeder\SeedingException;
use PDO;

/**
 * Lit le schéma RÉEL de la base (et non les migrations) : colonnes, types,
 * nullabilité, défauts, clés étrangères, contraintes UNIQUE (simples et
 * composites) et valeurs d'ENUM (type natif MySQL/PostgreSQL, ou CHECK IN
 * (...) tel que généré par les SchemaBuilder PostgreSQL/SQLite).
 *
 * Limites : seules les clés étrangères à UNE colonne sont reconnues.
 * Les requêtes PostgreSQL/MySQL suivent la documentation officielle mais
 * n'ont pas été exécutées contre un vrai serveur dans cet environnement.
 */
final class SchemaInspector
{
    /** @var array<string, TableSchema> */
    private array $cache = [];

    private ?string $driver = null;

    public function __construct(private readonly Connection $connection)
    {
    }

    public function driver(): string
    {
        return $this->driver ??= (string) $this->connection->getPdo()->getAttribute(PDO::ATTR_DRIVER_NAME);
    }

    public function forget(?string $table = null): void
    {
        if ($table === null) {
            $this->cache = [];

            return;
        }

        unset($this->cache[$table]);
    }

    /**
     * @return list<string>
     */
    public function tables(): array
    {
        $rows = match ($this->driver()) {
            'mysql' => $this->connection->select(
                "SELECT TABLE_NAME AS table_name FROM information_schema.TABLES "
                . "WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'"
            ),
            'pgsql' => $this->connection->select(
                "SELECT table_name FROM information_schema.tables "
                . "WHERE table_schema = current_schema() AND table_type = 'BASE TABLE'"
            ),
            'sqlite' => $this->connection->select(
                "SELECT name AS table_name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'"
            ),
            default => throw SeedingException::unsupportedDriver($this->driver()),
        };

        return array_values(array_map(static fn (array $row): string => (string) $row['table_name'], $rows));
    }

    public function inspect(string $table): TableSchema
    {
        return $this->cache[$table] ??= match ($this->driver()) {
            'mysql' => $this->inspectMySql($table),
            'pgsql' => $this->inspectPostgres($table),
            'sqlite' => $this->inspectSqlite($table),
            default => throw SeedingException::unsupportedDriver($this->driver()),
        };
    }

    // --- MySQL / MariaDB -----------------------------------------------------

    private function inspectMySql(string $table): TableSchema
    {
        $rows = $this->connection->select(
            'SELECT COLUMN_NAME AS column_name, DATA_TYPE AS data_type, COLUMN_TYPE AS column_type, '
            . 'CHARACTER_MAXIMUM_LENGTH AS char_length, NUMERIC_PRECISION AS num_precision, '
            . 'NUMERIC_SCALE AS num_scale, IS_NULLABLE AS is_nullable, COLUMN_DEFAULT AS column_default, '
            . 'COLUMN_KEY AS column_key, EXTRA AS extra '
            . 'FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? '
            . 'ORDER BY ORDINAL_POSITION',
            [$table]
        );

        if ($rows === []) {
            throw SeedingException::unknownTable($table);
        }

        $columns = [];

        foreach ($rows as $row) {
            $name = (string) $row['column_name'];
            $columnType = (string) $row['column_type'];
            $extra = strtolower((string) $row['extra']);
            $type = $this->normalizeType((string) $row['data_type']);

            $length = $row['char_length'] !== null ? (int) $row['char_length'] : null;

            // tinyint(1) = booleen MySQL : la largeur d'affichage porte l'information.
            if ($type === 'tinyint' && preg_match('/\((\d+)\)/', $columnType, $match) === 1) {
                $length = (int) $match[1];
            }

            $columns[$name] = new ColumnInfo(
                name: $name,
                type: $type,
                nullable: $row['is_nullable'] === 'YES',
                hasDefault: $row['column_default'] !== null,
                primary: $row['column_key'] === 'PRI',
                autoIncrement: str_contains($extra, 'auto_increment'),
                // « DEFAULT_GENERATED » (défaut par expression) n'est PAS une colonne générée.
                generated: str_contains($extra, 'virtual generated') || str_contains($extra, 'stored generated'),
                unsigned: str_contains(strtolower($columnType), 'unsigned'),
                length: $length,
                precision: $row['num_precision'] !== null ? (int) $row['num_precision'] : null,
                scale: $row['num_scale'] !== null ? (int) $row['num_scale'] : null,
                enumValues: $type === 'enum' ? $this->extractLiterals($columnType) : [],
            );
        }

        $foreignKeys = [];

        foreach ($this->connection->select(
            'SELECT COLUMN_NAME AS column_name, REFERENCED_TABLE_NAME AS ref_table, '
            . 'REFERENCED_COLUMN_NAME AS ref_column FROM information_schema.KEY_COLUMN_USAGE '
            . 'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND REFERENCED_TABLE_NAME IS NOT NULL',
            [$table]
        ) as $row) {
            $foreignKeys[] = new ForeignKeyInfo(
                (string) $row['column_name'],
                (string) $row['ref_table'],
                (string) $row['ref_column']
            );
        }

        $uniqueRows = $this->connection->select(
            'SELECT INDEX_NAME AS index_name, COLUMN_NAME AS column_name FROM information_schema.STATISTICS '
            . 'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND NON_UNIQUE = 0 '
            . 'ORDER BY INDEX_NAME, SEQ_IN_INDEX',
            [$table]
        );

        return new TableSchema($table, $columns, $foreignKeys, $this->groupSets($uniqueRows));
    }

    // --- PostgreSQL ------------------------------------------------------------

    private function inspectPostgres(string $table): TableSchema
    {
        $rows = $this->connection->select(
            'SELECT column_name, data_type, udt_name, character_maximum_length, numeric_precision, '
            . 'numeric_scale, is_nullable, column_default, is_identity, is_generated '
            . 'FROM information_schema.columns WHERE table_schema = current_schema() AND table_name = ? '
            . 'ORDER BY ordinal_position',
            [$table]
        );

        if ($rows === []) {
            throw SeedingException::unknownTable($table);
        }

        $regclass = '"' . str_replace('"', '""', $table) . '"';

        $primary = [];

        foreach ($this->connection->select(
            'SELECT a.attname AS column_name FROM pg_index ix '
            . 'JOIN pg_attribute a ON a.attrelid = ix.indrelid AND a.attnum = ANY(ix.indkey) '
            . 'WHERE ix.indrelid = ?::regclass AND ix.indisprimary',
            [$regclass]
        ) as $row) {
            $primary[(string) $row['column_name']] = true;
        }

        // CHECK (col IN (...)) mono-colonne : c'est ainsi que PostgresSchemaBuilder encode les enum.
        $checkEnums = [];

        foreach ($this->connection->select(
            'SELECT a.attname AS column_name, pg_get_constraintdef(c.oid) AS def FROM pg_constraint c '
            . 'JOIN pg_attribute a ON a.attrelid = c.conrelid AND a.attnum = ANY(c.conkey) '
            . "WHERE c.contype = 'c' AND c.conrelid = ?::regclass AND array_length(c.conkey, 1) = 1",
            [$regclass]
        ) as $row) {
            $definition = (string) $row['def'];

            if (stripos($definition, 'ANY') !== false || stripos($definition, ' IN ') !== false) {
                $literals = $this->extractLiterals($definition);

                if ($literals !== []) {
                    $checkEnums[(string) $row['column_name']] = $literals;
                }
            }
        }

        $columns = [];

        foreach ($rows as $row) {
            $name = (string) $row['column_name'];
            $dataType = (string) $row['data_type'];
            $default = $row['column_default'] !== null ? (string) $row['column_default'] : null;
            $auto = $row['is_identity'] === 'YES' || ($default !== null && str_starts_with($default, 'nextval('));

            $enumValues = $checkEnums[$name] ?? [];
            $type = $this->normalizeType($dataType);

            if ($dataType === 'USER-DEFINED') {
                $enumValues = $this->postgresEnumLabels((string) $row['udt_name']);
                $type = $enumValues !== [] ? 'enum' : 'other';
            } elseif ($enumValues !== []) {
                $type = 'enum';
            }

            $columns[$name] = new ColumnInfo(
                name: $name,
                type: $type,
                nullable: $row['is_nullable'] === 'YES',
                hasDefault: $default !== null && !$auto,
                primary: isset($primary[$name]),
                autoIncrement: $auto,
                generated: $row['is_generated'] === 'ALWAYS',
                length: $row['character_maximum_length'] !== null ? (int) $row['character_maximum_length'] : null,
                precision: $row['numeric_precision'] !== null ? (int) $row['numeric_precision'] : null,
                scale: $row['numeric_scale'] !== null ? (int) $row['numeric_scale'] : null,
                enumValues: $enumValues,
            );
        }

        $foreignKeys = [];

        foreach ($this->connection->select(
            'SELECT a.attname AS column_name, cl.relname AS ref_table, af.attname AS ref_column '
            . 'FROM pg_constraint c '
            . 'JOIN pg_attribute a ON a.attrelid = c.conrelid AND a.attnum = c.conkey[1] '
            . 'JOIN pg_class cl ON cl.oid = c.confrelid '
            . 'JOIN pg_attribute af ON af.attrelid = c.confrelid AND af.attnum = c.confkey[1] '
            . "WHERE c.contype = 'f' AND c.conrelid = ?::regclass AND array_length(c.conkey, 1) = 1",
            [$regclass]
        ) as $row) {
            $foreignKeys[] = new ForeignKeyInfo(
                (string) $row['column_name'],
                (string) $row['ref_table'],
                (string) $row['ref_column']
            );
        }

        $uniqueRows = $this->connection->select(
            'SELECT i.relname AS index_name, a.attname AS column_name FROM pg_index ix '
            . 'JOIN pg_class i ON i.oid = ix.indexrelid '
            . 'JOIN pg_attribute a ON a.attrelid = ix.indrelid AND a.attnum = ANY(ix.indkey) '
            . 'WHERE ix.indrelid = ?::regclass AND ix.indisunique AND ix.indpred IS NULL '
            . 'ORDER BY i.relname',
            [$regclass]
        );

        return new TableSchema($table, $columns, $foreignKeys, $this->groupSets($uniqueRows));
    }

    /**
     * @return list<string>
     */
    private function postgresEnumLabels(string $typeName): array
    {
        $rows = $this->connection->select(
            'SELECT e.enumlabel AS label FROM pg_type t JOIN pg_enum e ON e.enumtypid = t.oid '
            . 'WHERE t.typname = ? ORDER BY e.enumsortorder',
            [$typeName]
        );

        return array_values(array_map(static fn (array $row): string => (string) $row['label'], $rows));
    }

    // --- SQLite --------------------------------------------------------------------

    private function inspectSqlite(string $table): TableSchema
    {
        $quoted = $this->sqliteQuote($table);
        $info = $this->connection->select("PRAGMA table_xinfo({$quoted})");

        if ($info === []) {
            throw SeedingException::unknownTable($table);
        }

        $enums = $this->sqliteEnums($table);
        $primaryCount = count(array_filter($info, static fn (array $row): bool => (int) $row['pk'] > 0));

        $columns = [];

        foreach ($info as $row) {
            $hidden = (int) ($row['hidden'] ?? 0);

            if ($hidden === 1) {
                continue; // Colonne cachée de table virtuelle.
            }

            $name = (string) $row['name'];
            $raw = (string) $row['type'];
            $parsed = $this->parseRawType($raw);
            $isPrimary = (int) $row['pk'] > 0;

            // Une PK « INTEGER » unique est un alias de rowid : auto-incrémentée.
            $auto = $isPrimary && $primaryCount === 1 && strtoupper(trim($raw)) === 'INTEGER';

            $columns[$name] = new ColumnInfo(
                name: $name,
                type: isset($enums[$name]) ? 'enum' : $parsed['type'],
                nullable: (int) $row['notnull'] === 0 && !$isPrimary,
                hasDefault: $row['dflt_value'] !== null && !$auto,
                primary: $isPrimary,
                autoIncrement: $auto,
                generated: $hidden >= 2,
                unsigned: str_contains(strtolower($raw), 'unsigned'),
                length: $parsed['length'],
                precision: $parsed['precision'],
                scale: $parsed['scale'],
                enumValues: $enums[$name] ?? [],
            );
        }

        $foreignKeys = [];

        foreach ($this->connection->select("PRAGMA foreign_key_list({$quoted})") as $row) {
            $referencedTable = (string) $row['table'];
            $referencedColumn = $row['to'] !== null && $row['to'] !== ''
                ? (string) $row['to']
                : ($this->sqlitePrimaryKey($referencedTable) ?? 'id');

            $foreignKeys[] = new ForeignKeyInfo((string) $row['from'], $referencedTable, $referencedColumn);
        }

        $sets = [];

        foreach ($this->connection->select("PRAGMA index_list({$quoted})") as $index) {
            if ((int) $index['unique'] !== 1 || (int) ($index['partial'] ?? 0) === 1) {
                continue;
            }

            $set = [];

            foreach ($this->connection->select('PRAGMA index_info(' . $this->sqliteQuote((string) $index['name']) . ')') as $part) {
                if ($part['name'] === null) {
                    $set = []; // Index sur expression : non exploitable.
                    break;
                }

                $set[] = (string) $part['name'];
            }

            if ($set !== []) {
                $sets[] = $set;
            }
        }

        return new TableSchema($table, $columns, $foreignKeys, $sets);
    }

    /**
     * Retrouve les enum encodées en CHECK (col IN ('a', 'b')) dans le CREATE TABLE.
     *
     * @return array<string, list<string>>
     */
    private function sqliteEnums(string $table): array
    {
        $row = $this->connection->selectOne(
            "SELECT sql FROM sqlite_master WHERE type = 'table' AND name = ?",
            [$table]
        );

        if ($row === null || !is_string($row['sql'] ?? null)) {
            return [];
        }

        $enums = [];

        if (preg_match_all(
            '/CHECK\s*\(\s*["`\[]?([A-Za-z0-9_]+)["`\]]?\s+IN\s*\(([^)]*)\)/i',
            $row['sql'],
            $matches,
            PREG_SET_ORDER
        ) > 0) {
            foreach ($matches as $match) {
                $literals = $this->extractLiterals($match[2]);

                if ($literals !== []) {
                    $enums[$match[1]] = $literals;
                }
            }
        }

        return $enums;
    }

    private function sqlitePrimaryKey(string $table): ?string
    {
        foreach ($this->connection->select('PRAGMA table_info(' . $this->sqliteQuote($table) . ')') as $row) {
            if ((int) $row['pk'] === 1) {
                return (string) $row['name'];
            }
        }

        return null;
    }

    private function sqliteQuote(string $identifier): string
    {
        return '"' . str_replace('"', '""', $identifier) . '"';
    }

    // --- Outils communs ------------------------------------------------------------

    /**
     * @param list<array<string, mixed>> $rows Lignes {index_name, column_name}.
     * @return list<list<string>>
     */
    private function groupSets(array $rows): array
    {
        $groups = [];

        foreach ($rows as $row) {
            $groups[(string) $row['index_name']][] = (string) $row['column_name'];
        }

        return array_values($groups);
    }

    /**
     * @return list<string>
     */
    private function extractLiterals(string $sql): array
    {
        preg_match_all("/'((?:[^']|'')*)'/", $sql, $matches);

        return array_values(array_map(
            static fn (string $value): string => str_replace("''", "'", $value),
            $matches[1]
        ));
    }

    /**
     * @return array{type: string, length: ?int, precision: ?int, scale: ?int}
     */
    private function parseRawType(string $raw): array
    {
        $type = $this->normalizeType($raw);
        $length = null;
        $precision = null;
        $scale = null;

        if (preg_match('/\(\s*(\d+)\s*(?:,\s*(\d+)\s*)?\)/', $raw, $match) === 1) {
            if (in_array($type, ['varchar', 'char', 'tinyint'], true)) {
                $length = (int) $match[1];
            } elseif ($type === 'decimal') {
                $precision = (int) $match[1];
                $scale = isset($match[2]) ? (int) $match[2] : 0;
            }
        }

        return ['type' => $type, 'length' => $length, 'precision' => $precision, 'scale' => $scale];
    }

    private function normalizeType(string $raw): string
    {
        $type = strtolower(trim(preg_replace('/\(.*$/', '', trim($raw)) ?? ''));

        return match (true) {
            in_array($type, ['varchar', 'character varying', 'nvarchar', 'varying character', 'string'], true) => 'varchar',
            in_array($type, ['char', 'character', 'nchar', 'bpchar'], true) => 'char',
            str_ends_with($type, 'text') || $type === 'clob' => 'text',
            in_array($type, ['int', 'integer', 'mediumint', 'int4', 'serial'], true) => 'integer',
            in_array($type, ['bigint', 'int8', 'bigserial'], true) => 'bigint',
            in_array($type, ['smallint', 'int2'], true) => 'smallint',
            $type === 'tinyint' => 'tinyint',
            in_array($type, ['decimal', 'numeric', 'number'], true) => 'decimal',
            in_array($type, ['float', 'real', 'float4'], true) => 'float',
            in_array($type, ['double', 'double precision', 'float8'], true) => 'double',
            in_array($type, ['bool', 'boolean'], true) => 'boolean',
            $type === 'date' => 'date',
            $type === 'datetime' => 'datetime',
            str_starts_with($type, 'timestamp') => 'timestamp',
            str_starts_with($type, 'time') => 'time',
            $type === 'year' => 'year',
            in_array($type, ['json', 'jsonb'], true) => 'json',
            $type === 'uuid' => 'uuid',
            $type === 'enum' => 'enum',
            str_ends_with($type, 'blob') || in_array($type, ['bytea', 'binary', 'varbinary'], true) => 'blob',
            default => 'other',
        };
    }
}
