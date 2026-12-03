<?php

declare(strict_types=1);

namespace Core\Database\Seeder\Auto;

use Closure;
use Core\Database\Connection;
use Core\Database\Grammar\GrammarInterface;
use Core\Database\QueryException;
use Core\Database\Seeder\Faker\Faker;
use Core\Database\Seeder\Introspection\ColumnInfo;
use Core\Database\Seeder\Introspection\ForeignKeyInfo;
use Core\Database\Seeder\Introspection\SchemaInspector;
use Core\Database\Seeder\Introspection\TableSchema;
use Core\Database\Seeder\SeedingException;
use PDOException;

/**
 * Remplit des tables de données aléatoires en lisant leur schéma réel.
 *
 *   $auto = new AutoSeeder($connection, $grammar, new Faker('fr_FR'));
 *   $auto->seedMany(['users' => 50, 'posts' => 200]);   // ordre FK géré tout seul
 *
 * Clés étrangères :
 *  - ordre d'insertion parents -> enfants (tri topologique) ;
 *  - table parente vide et hors sélection : remplie automatiquement ;
 *  - clé nullable : NULL possible (taux nullRate) ;
 *  - auto-référence (parent_id) : les lignes pointent vers des lignes déjà insérées ;
 *  - cycle entre tables : une clé nullable est insérée à NULL puis mise à jour ;
 *  - cible non-PK (colonne UNIQUE référencée) : valeurs lues dans la colonne ciblée.
 *
 * Unicité (UNIQUE simple ou composite, y compris pivots) : registre en mémoire
 * préchargé avec l'existant, relance automatique des colonnes en collision,
 * repli par suffixe pour les textes, et filet de sécurité SAVEPOINT + relance
 * si la base signale quand même un doublon. Épuisement => SeedingException.
 */
final class AutoSeeder
{
    private const MAX_ATTEMPTS = 50;

    private Faker $faker;

    private ColumnValueGenerator $values;

    private SchemaInspector $inspector;

    private ReferencePool $pool;

    private UniqueRegistry $unique;

    /** @var list<string> */
    private array $excluded = ['migrations'];

    private float $nullRate = 0.1;

    private bool $useDefaults = true;

    private int $parentRows = 10;

    /** @var array<string, array<string, mixed>> */
    private array $overrides = [];

    public function __construct(
        private readonly Connection $connection,
        private readonly GrammarInterface $grammar,
        ?Faker $faker = null,
        ?SchemaInspector $inspector = null,
    ) {
        $this->faker = $faker ?? new Faker();
        $this->values = new ColumnValueGenerator($this->faker);
        $this->inspector = $inspector ?? new SchemaInspector($connection);
        $this->pool = new ReferencePool($connection, $grammar);
        $this->unique = new UniqueRegistry();
    }

    // --- Configuration ----------------------------------------------------------------

    public function locale(string $locale): self
    {
        $this->faker = $this->faker->withLocale($locale);
        $this->values = new ColumnValueGenerator($this->faker);

        return $this;
    }

    public function faker(): Faker
    {
        return $this->faker;
    }

    /** Tables jamais alimentées (« migrations » est exclue par défaut). */
    public function exclude(string ...$tables): self
    {
        $this->excluded = array_values(array_unique([...$this->excluded, ...$tables]));

        return $this;
    }

    /** Probabilité (0 à 1) qu'une colonne nullable reçoive NULL. */
    public function nullRate(float $rate): self
    {
        $this->nullRate = max(0.0, min(1.0, $rate));

        return $this;
    }

    /** true : les colonnes ayant un DEFAULT SQL sont laissées au défaut (sauf FK/UNIQUE/override). */
    public function useDefaults(bool $use = true): self
    {
        $this->useDefaults = $use;

        return $this;
    }

    /** Nombre de lignes générées dans une table parente vide. */
    public function parentRows(int $rows): self
    {
        $this->parentRows = max(1, $rows);

        return $this;
    }

    /**
     * Impose une valeur (ou un Closure fn(Faker $faker, array $rowSoFar): mixed)
     * pour des colonnes d'une table.
     *
     *   $auto->override('users', ['role' => 'member', 'name' => fn (Faker $f) => $f->name('female')]);
     *
     * @param array<string, mixed> $columns
     */
    public function override(string $table, array $columns): self
    {
        $this->overrides[$table] = [...($this->overrides[$table] ?? []), ...$columns];

        return $this;
    }

    public function clearOverrides(?string $table = null): self
    {
        if ($table === null) {
            $this->overrides = [];
        } else {
            unset($this->overrides[$table]);
        }

        return $this;
    }

    /** À appeler si les tables ont été vidées/modifiées hors d'AutoSeeder. */
    public function reset(): void
    {
        $this->unique = new UniqueRegistry();
        $this->pool = new ReferencePool($this->connection, $this->grammar);
        $this->inspector->forget();
    }

    // --- API ------------------------------------------------------------------------------

    public function seed(string $table, int $count): SeedReport
    {
        return $this->seedMany([$table => $count]);
    }

    public function seedAll(int $count = 10): SeedReport
    {
        $plan = [];

        foreach ($this->inspector->tables() as $table) {
            if (!in_array($table, $this->excluded, true)) {
                $plan[$table] = $count;
            }
        }

        return $this->seedMany($plan);
    }

    /**
     * @param array<string, int> $plan Nombre de lignes par table.
     */
    public function seedMany(array $plan): SeedReport
    {
        $report = new SeedReport();
        $counts = [];

        foreach ($plan as $table => $count) {
            $table = (string) $table;

            if ((int) $count < 1) {
                continue;
            }

            if (in_array($table, $this->excluded, true)) {
                $report->addNote("Table « {$table} » exclue : ignorée.");
                continue;
            }

            $counts[$table] = (int) $count;
        }

        if ($counts === []) {
            return $report;
        }

        $this->inspector->forget();
        $counts = $this->expandWithParents($counts, $report);

        $schemas = [];

        foreach (array_keys($counts) as $table) {
            $schemas[$table] = $this->inspector->inspect($table);
        }

        $resolution = (new DependencyResolver())->resolve($schemas);
        $report->setOrder($resolution['order']);

        $this->atomically(function () use ($resolution, $schemas, $counts, $report): void {
            foreach ($resolution['order'] as $table) {
                $report->record($table, $this->seedTable($schemas[$table], $counts[$table], $resolution['deferred'], $report));
                $this->pool->forget($table);
            }

            $this->fillDeferred($schemas, $resolution['deferred'], $report);
        });

        return $report;
    }

    // --- Tables parentes ----------------------------------------------------------------------

    /**
     * Ajoute à la sélection les tables parentes vides (récursivement), pour que
     * chaque clé étrangère obligatoire ait de quoi pointer.
     *
     * @param array<string, int> $counts
     * @return array<string, int>
     */
    private function expandWithParents(array $counts, SeedReport $report): array
    {
        $queue = array_keys($counts);

        while ($queue !== []) {
            $table = array_shift($queue);

            foreach ($this->inspector->inspect($table)->foreignKeys as $foreignKey) {
                $parent = $foreignKey->referencedTable;

                if (
                    $parent === $table
                    || isset($counts[$parent])
                    || in_array($parent, $this->excluded, true)
                    || $this->countRows($parent) > 0
                ) {
                    continue;
                }

                $counts[$parent] = $this->parentRows;
                $queue[] = $parent;
                $report->addNote(
                    "Table parente « {$parent} » vide : {$this->parentRows} lignes générées automatiquement pour « {$table} »."
                );
            }
        }

        return $counts;
    }

    // --- Alimentation d'une table --------------------------------------------------------------

    /**
     * @param array<string, array{table: string, column: string}> $deferred
     */
    private function seedTable(TableSchema $schema, int $count, array $deferred, SeedReport $report): int
    {
        $columns = $this->writableColumns($schema);

        if ($columns === []) {
            $report->addNote("Table « {$schema->name} » : aucune colonne à remplir, ignorée.");

            return 0;
        }

        $sets = $this->uniqueSetsFor($schema, $columns);

        foreach ($sets as $set) {
            $this->preload($schema->name, $set);
        }

        $selfKeys = $schema->selfReferencingKeys();

        // Charge l'existant AVANT la première insertion : add() ne fera ensuite que compléter.
        foreach ($selfKeys as $foreignKey) {
            $this->pool->values($schema->name, $foreignKey->referencedColumn);
        }

        $savepoint = $sets !== [];
        $inserted = 0;

        for ($i = 0; $i < $count; $i++) {
            for ($attempt = 1; ; $attempt++) {
                $row = $this->buildRow($schema, $columns, $deferred);
                $claims = $this->claimUnique($schema, $sets, $row, $deferred);

                try {
                    $this->insertRow($schema, $row, $savepoint);
                    break;
                } catch (QueryException $e) {
                    $this->releaseClaims($claims);

                    if (!$savepoint || $attempt >= self::MAX_ATTEMPTS || !$this->isUniqueViolation($e)) {
                        throw $e;
                    }
                }
            }

            $this->afterInsert($schema, $row, $selfKeys);
            $inserted++;
        }

        return $inserted;
    }

    /**
     * Colonnes à renseigner : tout sauf auto-incréments, colonnes générées et
     * (si useDefaults) colonnes ayant un DEFAULT SQL non contraint.
     *
     * @return list<ColumnInfo>
     */
    private function writableColumns(TableSchema $schema): array
    {
        $overridden = $this->overrides[$schema->name] ?? [];
        $uniqueNames = array_merge([], ...$schema->uniqueSets);
        $columns = [];

        foreach ($schema->columns as $column) {
            $isOverridden = array_key_exists($column->name, $overridden);

            if (($column->autoIncrement && !$isOverridden) || $column->generated) {
                continue;
            }

            $keepDefault = $this->useDefaults
                && $column->hasDefault
                && !$isOverridden
                && $schema->foreignKeyFor($column->name) === null
                && !in_array($column->name, $uniqueNames, true);

            if (!$keepDefault) {
                $columns[] = $column;
            }
        }

        return $columns;
    }

    /**
     * Seules les contraintes dont TOUTES les colonnes sont générées par nous
     * sont contrôlables ici.
     *
     * @param list<ColumnInfo> $writable
     * @return list<list<string>>
     */
    private function uniqueSetsFor(TableSchema $schema, array $writable): array
    {
        $names = array_map(static fn (ColumnInfo $column): string => $column->name, $writable);
        $sets = [];

        foreach ($schema->uniqueSets as $set) {
            if ($set !== [] && array_diff($set, $names) === []) {
                $sets[] = $set;
            }
        }

        return $sets;
    }

    // --- Construction d'une ligne ------------------------------------------------------------------

    /**
     * @param list<ColumnInfo> $columns
     * @param array<string, array{table: string, column: string}> $deferred
     * @return array<string, mixed>
     */
    private function buildRow(TableSchema $schema, array $columns, array $deferred): array
    {
        $row = [];

        foreach ($columns as $column) {
            $row[$column->name] = $this->makeValue($schema, $column, $deferred, $row);
        }

        // updated_at ne peut pas précéder created_at.
        if (
            is_string($row['created_at'] ?? null)
            && is_string($row['updated_at'] ?? null)
            && $row['updated_at'] < $row['created_at']
        ) {
            $row['updated_at'] = $row['created_at'];
        }

        return $row;
    }

    /**
     * @param array<string, array{table: string, column: string}> $deferred
     * @param array<string, mixed> $row Colonnes déjà générées de la ligne.
     */
    private function makeValue(TableSchema $schema, ColumnInfo $column, array $deferred, array $row): mixed
    {
        $overridden = $this->overrides[$schema->name] ?? [];

        if (array_key_exists($column->name, $overridden)) {
            $override = $overridden[$column->name];

            return $override instanceof Closure ? $override($this->faker, $row) : $override;
        }

        $foreignKey = $schema->foreignKeyFor($column->name);

        if ($foreignKey !== null) {
            return $this->makeReference($schema, $column, $foreignKey, $deferred);
        }

        if (
            $column->nullable
            && !$column->primary
            && !in_array($column->name, ['created_at', 'updated_at'], true)
            && !$this->inUniqueSet($schema, $column->name)
            && $this->faker->random()->chance($this->nullRate)
        ) {
            return null;
        }

        return $this->values->generate($schema->name, $column);
    }

    /**
     * @param array<string, array{table: string, column: string}> $deferred
     */
    private function makeReference(TableSchema $schema, ColumnInfo $column, ForeignKeyInfo $foreignKey, array $deferred): mixed
    {
        if (isset($deferred[$schema->name . '.' . $column->name])) {
            return null; // Renseignée plus tard par fillDeferred().
        }

        $selfReference = $foreignKey->referencedTable === $schema->name;
        $candidates = $this->pool->values($foreignKey->referencedTable, $foreignKey->referencedColumn);

        if ($candidates === []) {
            if ($column->nullable) {
                return null;
            }

            throw SeedingException::emptyReference(
                $schema->name,
                $column->name,
                $foreignKey->referencedTable,
                $selfReference
            );
        }

        if ($column->nullable) {
            // Auto-référence : davantage de racines pour obtenir une vraie arborescence.
            $rate = $selfReference ? max($this->nullRate, 0.3) : $this->nullRate;

            if ($this->faker->random()->chance($rate)) {
                return null;
            }
        }

        return $this->faker->random()->pick($candidates);
    }

    private function inUniqueSet(TableSchema $schema, string $column): bool
    {
        foreach ($schema->uniqueSets as $set) {
            if (in_array($column, $set, true)) {
                return true;
            }
        }

        return false;
    }

    // --- Unicité -----------------------------------------------------------------------------------

    /**
     * Réserve les valeurs de la ligne pour chaque contrainte UNIQUE ; en cas de
     * collision, régénère les colonnes concernées (jusqu'à MAX_ATTEMPTS).
     *
     * @param list<list<string>> $sets
     * @param array<string, mixed> $row
     * @param array<string, array{table: string, column: string}> $deferred
     * @return list<array{0: string, 1: string}> Réservations effectuées.
     */
    private function claimUnique(TableSchema $schema, array $sets, array &$row, array $deferred): array
    {
        $claims = [];

        foreach ($sets as $set) {
            $scope = UniqueRegistry::scope($schema->name, $set);

            for ($attempt = 1; ; $attempt++) {
                $values = [];

                foreach ($set as $name) {
                    $values[] = $row[$name];
                }

                if (in_array(null, $values, true)) {
                    break; // NULL ne viole jamais UNIQUE.
                }

                $key = UniqueRegistry::keyFor($values);

                if ($this->unique->claim($scope, $key)) {
                    $claims[] = [$scope, $key];
                    break;
                }

                if ($attempt >= self::MAX_ATTEMPTS) {
                    $variant = $this->claimVariant($schema, $set, $scope, $row);

                    if ($variant === null) {
                        $this->releaseClaims($claims);

                        throw SeedingException::uniqueExhausted($schema->name, $set, self::MAX_ATTEMPTS);
                    }

                    $claims[] = $variant;
                    break;
                }

                foreach ($set as $name) {
                    $row[$name] = $this->makeValue($schema, $schema->columns[$name], $deferred, $row);
                }
            }
        }

        return $claims;
    }

    /**
     * Dernier recours pour une colonne texte unique : suffixe numérique.
     *
     * @param list<string> $set
     * @param array<string, mixed> $row
     * @return array{0: string, 1: string}|null
     */
    private function claimVariant(TableSchema $schema, array $set, string $scope, array &$row): ?array
    {
        if (count($set) !== 1) {
            return null;
        }

        $column = $schema->columns[$set[0]];
        $base = $row[$set[0]];

        if (!is_string($base) || !in_array($column->type, ['varchar', 'char', 'text'], true)) {
            return null;
        }

        for ($n = 2; $n <= 10000; $n++) {
            $candidate = $this->variant($base, $n, $column->length);
            $key = UniqueRegistry::keyFor([$candidate]);

            if ($this->unique->claim($scope, $key)) {
                $row[$set[0]] = $candidate;

                return [$scope, $key];
            }
        }

        return null;
    }

    private function variant(string $value, int $n, ?int $length): string
    {
        $suffix = (string) $n;
        $at = strrpos($value, '@');

        // E-mail : le suffixe va avant le « @ » pour rester une adresse valide.
        if ($at !== false) {
            return substr($value, 0, $at) . $suffix . substr($value, $at);
        }

        $room = $length === null ? null : max(0, $length - strlen($suffix) - 1);
        $candidate = mb_substr($value, 0, $room) . '-' . $suffix;

        return $length === null ? $candidate : mb_substr($candidate, 0, $length);
    }

    /**
     * @param list<array{0: string, 1: string}> $claims
     */
    private function releaseClaims(array $claims): void
    {
        foreach ($claims as [$scope, $key]) {
            $this->unique->release($scope, $key);
        }
    }

    /**
     * Charge une fois les valeurs déjà présentes en base dans le registre.
     *
     * @param list<string> $set
     */
    private function preload(string $table, array $set): void
    {
        $scope = UniqueRegistry::scope($table, $set);

        if ($this->unique->isLoaded($scope)) {
            return;
        }

        $columns = implode(', ', array_map(fn (string $c): string => $this->grammar->wrapIdentifier($c), $set));
        $rows = $this->connection->select(
            'SELECT ' . $columns . ' FROM ' . $this->grammar->wrapIdentifier($table) . ' LIMIT 200000'
        );

        foreach ($rows as $existing) {
            $values = array_values($existing);

            if (!in_array(null, $values, true)) {
                $this->unique->claim($scope, UniqueRegistry::keyFor($values));
            }
        }

        $this->unique->markLoaded($scope);
    }

    private function isUniqueViolation(QueryException $e): bool
    {
        $previous = $e->getPrevious();

        if (!$previous instanceof PDOException) {
            return false;
        }

        $state = (string) ($previous->errorInfo[0] ?? $previous->getCode());
        $message = strtolower($previous->getMessage());

        return $state === '23505'
            || ($state === '23000' && (str_contains($message, 'unique') || str_contains($message, 'duplicate')));
    }

    // --- Écriture -----------------------------------------------------------------------------------

    /**
     * @param array<string, mixed> $row
     */
    private function insertRow(TableSchema $schema, array $row, bool $savepoint): void
    {
        $columns = implode(', ', array_map(
            fn (string $name): string => $this->grammar->wrapIdentifier($name),
            array_keys($row)
        ));

        $sql = 'INSERT INTO ' . $this->grammar->wrapIdentifier($schema->name)
            . ' (' . $columns . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')';

        $bindings = array_map(fn (mixed $value): mixed => $this->toBinding($value), array_values($row));

        // SAVEPOINT : sur PostgreSQL, une erreur sans savepoint rend toute la transaction inutilisable.
        $pdo = $this->connection->getPdo();

        if ($savepoint) {
            $pdo->exec('SAVEPOINT seed_row');
        }

        try {
            $this->connection->insert($sql, $bindings);
        } catch (QueryException $e) {
            if ($savepoint) {
                $pdo->exec('ROLLBACK TO SAVEPOINT seed_row');
                $pdo->exec('RELEASE SAVEPOINT seed_row');
            }

            throw $e;
        }

        if ($savepoint) {
            $pdo->exec('RELEASE SAVEPOINT seed_row');
        }
    }

    private function toBinding(mixed $value): mixed
    {
        return match (true) {
            is_bool($value) => (int) $value,
            is_array($value), is_object($value) => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            default => $value,
        };
    }

    /**
     * Enregistre la ligne comme parent possible pour les lignes suivantes (auto-référence).
     *
     * @param array<string, mixed> $row
     * @param list<ForeignKeyInfo> $selfKeys
     */
    private function afterInsert(TableSchema $schema, array $row, array $selfKeys): void
    {
        foreach ($selfKeys as $foreignKey) {
            $value = $row[$foreignKey->referencedColumn] ?? null;

            if ($value === null) {
                $auto = $schema->autoIncrementColumn();

                if ($auto !== null && $auto->name === $foreignKey->referencedColumn) {
                    $value = (int) $this->connection->lastInsertId();
                }
            }

            if ($value !== null) {
                $this->pool->add($schema->name, $foreignKey->referencedColumn, $value);
            }
        }
    }

    /**
     * Deuxième temps des cycles : renseigne les clés insérées à NULL.
     * Attention : met à jour TOUTES les lignes de la table dont la colonne
     * est NULL (y compris des lignes antérieures à cette génération).
     *
     * @param array<string, TableSchema> $schemas
     * @param array<string, array{table: string, column: string}> $deferred
     */
    private function fillDeferred(array $schemas, array $deferred, SeedReport $report): void
    {
        foreach ($deferred as $entry) {
            $schema = $schemas[$entry['table']];
            $foreignKey = $schema->foreignKeyFor($entry['column']);
            $primary = $schema->primaryKey();

            if ($foreignKey === null) {
                continue;
            }

            if (count($primary) !== 1) {
                throw SeedingException::deferredNeedsPrimaryKey($entry['table'], $entry['column']);
            }

            $this->pool->forget($foreignKey->referencedTable);
            $candidates = $this->pool->values($foreignKey->referencedTable, $foreignKey->referencedColumn);

            if ($candidates === []) {
                continue;
            }

            $table = $this->grammar->wrapIdentifier($schema->name);
            $column = $this->grammar->wrapIdentifier($entry['column']);
            $primaryColumn = $this->grammar->wrapIdentifier($primary[0]);

            $rows = $this->connection->select(
                "SELECT {$primaryColumn} AS pk_value FROM {$table} WHERE {$column} IS NULL"
            );

            foreach ($rows as $row) {
                if ($this->faker->random()->chance($this->nullRate)) {
                    continue;
                }

                $this->connection->update(
                    "UPDATE {$table} SET {$column} = ? WHERE {$primaryColumn} = ?",
                    [$this->faker->random()->pick($candidates), $row['pk_value']]
                );
            }

            $report->addDeferred($entry['table'], $entry['column']);
        }
    }

    // --- Divers ---------------------------------------------------------------------------------------

    private function countRows(string $table): int
    {
        $row = $this->connection->selectOne(
            'SELECT COUNT(*) AS total_rows FROM ' . $this->grammar->wrapIdentifier($table)
        );

        return (int) ($row['total_rows'] ?? 0);
    }

    /**
     * Connection::transaction() commit même une transaction ouverte par
     * l'appelant : on ne l'utilise donc que si aucune n'est en cours, pour
     * qu'un SeederRunner (ou un Seeder::transaction) reste atomique.
     */
    private function atomically(Closure $work): void
    {
        if ($this->connection->getPdo()->inTransaction()) {
            $work();

            return;
        }

        $this->connection->transaction($work);
    }
}
