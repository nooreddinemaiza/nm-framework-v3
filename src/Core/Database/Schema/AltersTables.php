<?php

declare(strict_types=1);

namespace Core\Database\Schema;

use Closure;
use LogicException;

/**
 * Logique commune de modification de tables existantes (ALTER TABLE),
 * partagée par les trois SchemaBuilder. Chaque moteur fournit ses propres
 * compileAlter() et compileDrop*().
 *
 * Utilisée à travers MySqlAlterations / PostgresAlterations / SqliteAlterations.
 */
trait AltersTables
{
    public function rename(string $from, string $to): void
    {
        $this->connection->statement(
            'ALTER TABLE ' . $this->wrap($from) . ' RENAME TO ' . $this->wrap($to)
        );
    }

    /**
     * @return list<string>
     */
    abstract private function compileAlter(Blueprint $blueprint): array;

    abstract private function compileDropIndex(string $table, string $name): string;

    abstract private function compileDropUnique(string $table, string $name): string;

    abstract private function compileDropForeign(string $table, string $name): string;

    /**
     * true si le moteur refuse d'ajouter une colonne NOT NULL sans défaut
     * même sur une table vide (SQLite).
     */
    abstract private function requiresDefaultEvenIfEmpty(): bool;

    abstract private function wrap(string $identifier): string;

    /**
     * Ajouter une colonne NOT NULL sans valeur par défaut à une table qui
     * contient déjà des lignes est impossible : que mettre dans les lignes
     * existantes ? On échoue explicitement avec la marche à suivre plutôt que
     * de laisser le moteur produire une erreur (ou pire, des valeurs implicites).
     */
    private function assertAlterable(Blueprint $blueprint): void
    {
        $table = $blueprint->getTable();
        $isEmpty = null;

        foreach ($blueprint->getColumns() as $column) {
            if ($column->isChange() && ($column->primary || $column->autoIncrement)) {
                throw new LogicException(
                    "Modifier la clé primaire / l'auto-incrément de « {$table}.{$column->name} » "
                    . "n'est pas supporté par change()."
                );
            }

            if (
                $column->isChange()
                || $column->isNullable()
                || $column->hasDefault()
                || $column->isUseCurrent()
                || $column->autoIncrement
            ) {
                continue;
            }

            if (!$this->requiresDefaultEvenIfEmpty()) {
                $isEmpty ??= $this->connection->selectOne(
                    'SELECT 1 FROM ' . $this->wrap($table) . ' LIMIT 1'
                ) === null;

                if ($isEmpty) {
                    continue;
                }
            }

            throw new LogicException(
                "Impossible d'ajouter la colonne NOT NULL « {$column->name} » à « {$table} » sans valeur par défaut. "
                . "Utilisez ->nullable() ou ->default(...), puis (si besoin) remplissez les lignes existantes "
                . "et resserrez avec ->nullable(false)->change()."
            );
        }
    }

    /**
     * Commandes drop/ *rename*, exécutées dans l'ordre où elles ont été
     * déclarées (à vous de placer dropForeign avant dropColumn, etc.).
     *
     * @return list<string>
     */
    private function compileCommands(Blueprint $blueprint): array
    {
        $table = $blueprint->getTable();
        $alter = 'ALTER TABLE ' . $this->wrap($table) . ' ';
        $result = [];

        foreach ($blueprint->getCommands() as $command) {
            $name = $command['name'];

            $result[] = match ($command['type']) {
                'dropColumn' => $alter . 'DROP COLUMN ' . $this->wrap($name),
                'renameColumn' => $alter . 'RENAME COLUMN ' . $this->wrap($name)
                    . ' TO ' . $this->wrap($command['to'] ?? ''),
                'dropIndex' => $this->compileDropIndex($table, $name),
                'dropUnique' => $this->compileDropUnique($table, $name),
                'dropForeign' => $this->compileDropForeign($table, $name),
                default => throw new LogicException("Commande inconnue : {$command['type']}"),
            };
        }

        return $result;
    }

    /**
     * Modifie une table existante SANS la recréer : les données sont conservées.
     *
     *   $schema->table('users', function (Blueprint $table): void {
     *       $table->string('phone', 20)->nullable();      // ajoute une colonne
     *       $table->string('name', 150)->change();        // modifie une colonne
     *       $table->renameColumn('login', 'username');    // renomme
     *       $table->dropColumn('legacy_flag');            // supprime
     *       $table->index(['phone']);                     // ajoute un index
     *   });
     *
     * @param Closure(Blueprint): void $callback
     */
    public function table(string $table, Closure $callback): void
    {
        $blueprint = new Blueprint($table);
        $callback($blueprint);

        $this->applyAlter($blueprint);
    }

    public function alter(string $table, ?Closure $add = null, ?Closure $modify = null, ?Closure $drop = null): void
    {
        $blueprint = new Blueprint($table);

        if ($add !== null) {
            $add($blueprint);
        }

        $offset = count($blueprint->getColumns());

        if ($modify !== null) {
            $modify($blueprint);

            foreach (array_slice($blueprint->getColumns(), $offset) as $column) {
                $column->change();
            }
        }

        if ($drop !== null) {
            $drop($blueprint);
        }

        $this->applyAlter($blueprint);
    }

    public function diff(string $table, Closure $desired, bool $dropMissing = false): array
    {
        return $this->planSync($table, $desired, $dropMissing)['report'];
    }

    public function sync(string $table, Closure $desired, bool $dropMissing = false): array
    {
        if (!$this->hasTable($table)) {
            $report = $this->planSync($table, $desired, $dropMissing)['report'];
            $this->create($table, $desired);

            return $report;
        }

        ['blueprint' => $blueprint, 'report' => $report] = $this->planSync($table, $desired, $dropMissing);

        if ($report['add'] !== [] || $report['change'] !== [] || $report['drop'] !== []) {
            $this->applyAlter($blueprint);
        }

        return $report;
    }

    /** @return array<string, array{type: string, nullable: bool, default: ?string, primary: bool}> */
    abstract public function getColumns(string $table): array;

    /** true si le moteur gère UNSIGNED (MySQL). */
    abstract private function supportsUnsigned(): bool;

    abstract private function mapType(ColumnDefinition $column): string;

    private function applyAlter(Blueprint $blueprint): void
    {
        $this->assertAlterable($blueprint);

        foreach ($this->compileAlter($blueprint) as $statement) {
            $this->connection->statement($statement);
        }
    }

    /**
     * @return array{blueprint: Blueprint|null, report: array{add: list<string>, change: array<string, list<string>>, drop: list<string>}}
     */
    private function planSync(string $table, Closure $desired, bool $dropMissing): array
    {
        $target = new Blueprint($table);
        $desired($target);

        $report = ['add' => [], 'change' => [], 'drop' => []];

        if (!$this->hasTable($table)) {
            $report['add'] = array_map(fn(ColumnDefinition $c): string => $c->name, $target->getColumns());

            return ['blueprint' => null, 'report' => $report];
        }

        $existing = $this->getColumns($table);
        $alter = new Blueprint($table);

        $foreignKeys = [];
        foreach ($target->getForeignKeys() as $foreignKey) {
            $foreignKeys[$foreignKey->getColumn()] = $foreignKey;
        }

        foreach ($target->getColumns() as $column) {
            $current = $existing[$column->name] ?? null;

            if ($current === null) {
                $alter->adopt($column, $foreignKeys[$column->name] ?? null);
                $report['add'][] = $column->name;

                continue;
            }

            // La clé primaire / l'auto-incrément ne se modifient pas via sync().
            if ($column->primary || $column->autoIncrement) {
                continue;
            }

            $diffs = $this->columnDiffs($column, $current);

            if ($diffs !== []) {
                // unique()/index() existent déjà : ne pas les recréer.
                $column->unique(false)->index(false)->change();
                $alter->adopt($column);
                $report['change'][$column->name] = $diffs;
            }
        }

        if ($dropMissing) {
            $wanted = array_flip(array_map(fn(ColumnDefinition $c): string => $c->name, $target->getColumns()));
            $missing = array_keys(array_diff_key($existing, $wanted));

            if ($missing !== []) {
                $alter->dropColumn(...$missing);
                $report['drop'] = $missing;
            }
        }

        return ['blueprint' => $alter, 'report' => $report];
    }

    /**
     * @param array{type: string, nullable: bool, default: ?string, primary: bool} $current
     * @return list<string> Différences lisibles ; vide si la colonne est conforme.
     */
    private function columnDiffs(ColumnDefinition $column, array $current): array
    {
        $diffs = [];

        $wantType = $this->normalizeType($this->mapType($column))
            . ($this->supportsUnsigned() && $column->isUnsigned() ? ' unsigned' : '');
        $haveType = $this->normalizeType($current['type']);

        if (!$this->supportsUnsigned()) {
            $haveType = str_replace(' unsigned', '', $haveType);
        }

        if ($wantType !== $haveType) {
            $diffs[] = "type : {$haveType} → {$wantType}";
        }

        if ($column->isNullable() !== $current['nullable']) {
            $diffs[] = 'nullable : ' . ($current['nullable'] ? 'oui' : 'non')
                . ' → ' . ($column->isNullable() ? 'oui' : 'non');
        }

        $wantDefault = $column->hasDefault()
            ? $this->normalizeDefault($column->getDefault())
            : ($column->isUseCurrent() ? 'current_timestamp' : null);
        $haveDefault = $this->normalizeDefault($current['default']);

        if ($wantDefault !== $haveDefault) {
            $diffs[] = 'default : ' . ($haveDefault ?? 'aucun') . ' → ' . ($wantDefault ?? 'aucun');
        }

        return $diffs;
    }

    /** Ramène les notations de chaque moteur (int(11), character varying...) à une forme commune. */
    private function normalizeType(string $type): string
    {
        $aliases = [
            'int' => 'integer',
            'int4' => 'integer',
            'int8' => 'bigint',
            'int2' => 'smallint',
            'character varying' => 'varchar',
            'character' => 'char',
            'bool' => 'boolean',
            'double precision' => 'double',
            'numeric' => 'decimal',
            'timestamp without time zone' => 'timestamp',
        ];

        $type = trim((string) preg_replace('/\s+/', ' ', $type));
        $unsigned = preg_match('/\sunsigned\b/i', $type) === 1;
        $type = trim((string) preg_replace('/\sunsigned\b/i', '', $type));

        if (!preg_match('/^([A-Za-z ]+?)\s*(\(.*\))?$/', $type, $m)) {
            return strtolower($type);
        }

        $base = strtolower(trim($m[1]));
        $base = $aliases[$base] ?? $base;
        $args = $m[2] ?? '';

        if ($base === 'tinyint' && $args === '(1)') {
            $base = 'boolean';
            $args = '';
        } elseif (in_array($base, ['integer', 'bigint', 'smallint', 'tinyint', 'mediumint'], true)) {
            $args = '';
        } elseif ($base === 'enum') {
            $args = (string) preg_replace("/'\s*,\s*'/", "','", $args);
        } else {
            $args = (string) preg_replace('/\s+/', '', $args);
        }

        return $base . $args . ($unsigned ? ' unsigned' : '');
    }

    private function normalizeDefault(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        $string = trim((string) $value);
        // Cast Postgres : 'member'::character varying
        $string = (string) preg_replace('/::[a-z_ ]+(\(\d+(,\d+)?\))?(\[\])?$/i', '', $string);
        $string = trim($string, "'\"");
        $lower = strtolower($string);

        return match (true) {
            $lower === 'null' => null,
            $lower === 'true' => '1',
            $lower === 'false' => '0',
            str_starts_with($lower, 'current_timestamp'), $lower === 'now()' => 'current_timestamp',
            default => $string,
        };
    }
}