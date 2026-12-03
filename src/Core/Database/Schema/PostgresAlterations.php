<?php

declare(strict_types=1);

namespace Core\Database\Schema;

/**
 * À utiliser dans PostgresSchemaBuilder : `use PostgresAlterations;`
 *
 * ->change() enchaîne plusieurs ALTER COLUMN (DROP DEFAULT, TYPE ... USING,
 * SET/DROP NOT NULL, SET DEFAULT) : la colonne est redéfinie dans son
 * ensemble, comme sous MySQL. Le cast "USING col::type" échoue si les données
 * ne sont pas convertibles (erreur native, la transaction du Migrator annule tout).
 */
trait PostgresAlterations
{
    use AltersTables;

    public function hasColumn(string $table, string $column): bool
    {
        return $this->connection->selectOne(
            "SELECT column_name FROM information_schema.columns"
            . " WHERE table_schema = 'public' AND table_name = ? AND column_name = ?",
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

        foreach ($columns as $column) {
            if ($column->isChange()) {
                array_push($statements, ...$this->compileChange($table, $column));

                continue;
            }

            $statements[] = $alter . 'ADD COLUMN ' . $this->compileColumn($column);
        }

        $constraints = [
            ...$this->compileUniqueConstraints($table, $columns),
            ...$this->compileCompositeConstraints($blueprint->getUniqueConstraints()),
            ...$this->compileChecks($blueprint->getChecks()),
            ...$this->compileForeignKeys($table, $blueprint->getForeignKeys()),
        ];

        foreach ($constraints as $constraint) {
            $statements[] = $alter . 'ADD ' . $constraint;
        }

        // Index simples : CREATE INDEX séparés, comme à la création.
        array_push($statements, ...$this->compileIndexStatements($blueprint));

        return $statements;
    }

    /**
     * @return list<string>
     */
    public function compileChange(string $table, ColumnDefinition $column): array
    {
        $col = $this->wrap($column->name);
        $prefix = 'ALTER TABLE ' . $this->wrap($table) . ' ALTER COLUMN ' . $col . ' ';
        $type = $this->mapType($column);

        // Défaut retiré avant le changement de type (il pourrait ne pas être
        // convertible), puis reposé ensuite.
        $statements = [
            $prefix . 'DROP DEFAULT',
            $prefix . 'TYPE ' . $type . ' USING ' . $col . '::' . $type,
            $prefix . ($column->isNullable() ? 'DROP NOT NULL' : 'SET NOT NULL'),
        ];

        if ($column->hasDefault()) {
            $statements[] = $prefix . 'SET DEFAULT ' . $this->formatDefault($column->getDefault());
        } elseif ($column->isUseCurrent()) {
            $statements[] = $prefix . 'SET DEFAULT CURRENT_TIMESTAMP';
        }

        if ($column->type === 'enum') {
            // Nom généré automatiquement par PostgreSQL pour un CHECK de colonne.
            $check = $this->wrap($table . '_' . $column->name . '_check');

            $statements[] = 'ALTER TABLE ' . $this->wrap($table) . ' DROP CONSTRAINT IF EXISTS ' . $check;
            $statements[] = 'ALTER TABLE ' . $this->wrap($table) . ' ADD CONSTRAINT ' . $check
                . ' CHECK (' . $col . ' IN (' . $this->formatEnumValues($column->getEnumValues()) . '))';
        }

        return $statements;
    }

    public function requiresDefaultEvenIfEmpty(): bool
    {
        return false;
    }

    public function compileDropIndex(string $table, string $name): string
    {
        return 'DROP INDEX ' . $this->wrap($name);
    }

    public function compileDropUnique(string $table, string $name): string
    {
        return 'ALTER TABLE ' . $this->wrap($table) . ' DROP CONSTRAINT ' . $this->wrap($name);
    }

    public function compileDropForeign(string $table, string $name): string
    {
        return 'ALTER TABLE ' . $this->wrap($table) . ' DROP CONSTRAINT ' . $this->wrap($name);
    }
    public function supportsUnsigned(): bool
    {
        return false;
    }

    public function getColumns(string $table): array
    {
        $columns = [];

        foreach ($this->connection->select(
            'SELECT a.attname AS name, format_type(a.atttypid, a.atttypmod) AS type,'
            . ' NOT a.attnotnull AS nullable, pg_get_expr(d.adbin, d.adrelid) AS dflt,'
            . ' COALESCE(i.indisprimary, false) AS is_primary'
            . ' FROM pg_attribute a'
            . ' JOIN pg_class c ON c.oid = a.attrelid'
            . ' JOIN pg_namespace n ON n.oid = c.relnamespace'
            . ' LEFT JOIN pg_attrdef d ON d.adrelid = a.attrelid AND d.adnum = a.attnum'
            . ' LEFT JOIN pg_index i ON i.indrelid = a.attrelid AND i.indisprimary AND a.attnum = ANY(i.indkey)'
            . " WHERE n.nspname = 'public' AND c.relname = ? AND a.attnum > 0 AND NOT a.attisdropped"
            . ' ORDER BY a.attnum',
            [$table]
        ) as $row) {
            $default = $row['dflt'] === null ? null : (string) $row['dflt'];

            $columns[(string) $row['name']] = [
                'type' => (string) $row['type'],
                'nullable' => (bool) $row['nullable'],
                // nextval(...) = colonne SERIAL : pas un vrai défaut métier.
                'default' => $default !== null && str_starts_with($default, 'nextval(') ? null : $default,
                'primary' => (bool) $row['is_primary'],
            ];
        }

        return $columns;
    }
}