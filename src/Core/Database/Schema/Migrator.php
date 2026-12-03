<?php

declare(strict_types=1);

namespace Core\Database\Schema;

use Closure;
use Core\Database\Connection;
use PDO;
use RuntimeException;

final class Migrator
{
    private const TABLE = 'migrations';

    /** @var Closure(string, string): void|null */
    private ?Closure $listener = null;

    public function __construct(
        private readonly Connection $connection,
        private readonly SchemaBuilderInterface $schema,
        private readonly bool $transactional = true,
    ) {
    }

    /**
     * Écoute la progression : function (string $event, string $name): void
     * Événements : "migrating", "migrated", "rolling_back", "rolled_back".
     *
     * @param Closure(string, string): void $listener
     */
    public function listen(Closure $listener): self
    {
        $this->listener = $listener;

        return $this;
    }

    // ------------------------------------------------------------------
    // Exécution
    // ------------------------------------------------------------------

    /**
     * Exécute les migrations en attente, toutes dans le même batch.
     *
     * @param array<string, Migration> $migrations Nom => instance, dans l'ordre voulu.
     * @param int|null $steps Limite le nombre de migrations exécutées (null = toutes).
     * @return list<string> Noms des migrations exécutées.
     */
    public function run(array $migrations, ?int $steps = null): array
    {
        $this->ensureMigrationsTableExists();

        $pending = $this->pending($migrations);

        if ($steps !== null) {
            $pending = array_slice($pending, 0, max(0, $steps), true);
        }

        if ($pending === []) {
            return [];
        }

        $batch = $this->getLastBatchNumber() + 1;
        $ran = [];

        foreach ($pending as $name => $migration) {
            $this->emit('migrating', $name);

            $this->atomically(function () use ($migration, $name, $batch): void {
                $migration->up($this->schema);
                $this->recordMigration($name, $batch);
            });

            $this->emit('migrated', $name);
            $ran[] = $name;
        }

        return $ran;
    }
    public function runOnly(array $migrations): array
    {
        return $this->run($migrations);
    }
    /**
     * Annule des migrations, les plus récentes d'abord.
     *
     * - $steps = null : annule le dernier batch complet (comportement par défaut).
     * - $steps = N    : annule les N dernières migrations, quel que soit leur batch.
     *
     * @param array<string, Migration> $migrations Doit contenir les migrations à annuler.
     * @return list<string> Noms des migrations annulées.
     */
    public function rollback(array $migrations, ?int $steps = null): array
    {
        $this->ensureMigrationsTableExists();

        if ($steps === null) {
            $rows = $this->connection->select(
                'SELECT name FROM ' . self::TABLE
                . ' WHERE batch = ? ORDER BY id DESC',
                [$this->getLastBatchNumber()]
            );
        } else {
            // LIMIT n'est pas fiable en paramètre lié sous PDO/MariaDB : $steps est un int
            // contrôlé côté PHP, l'interpolation est sûre.
            $rows = $this->connection->select(
                'SELECT name FROM ' . self::TABLE . ' ORDER BY id DESC LIMIT ' . max(1, $steps)
            );
        }

        return $this->rollbackNames(array_column($rows, 'name'), $migrations);
    }
    /**
     * Annule uniquement les migrations fournies (si elles ont été exécutées),
     * dans l'ordre inverse de leur exécution réelle.
     *
     * @param array<string, Migration> $migrations
     * @return list<string> Noms des migrations annulées.
     */
    public function rollbackOnly(array $migrations): array
    {
        $this->ensureMigrationsTableExists();

        if ($migrations === []) {
            return [];
        }

        $names = array_map('strval', array_keys($migrations));
        $placeholders = implode(', ', array_fill(0, count($names), '?'));

        $rows = $this->connection->select(
            'SELECT name FROM ' . self::TABLE
            . " WHERE name IN ({$placeholders}) ORDER BY id DESC",
            $names
        );

        return $this->rollbackNames(array_column($rows, 'name'), $migrations);
    }
    /**
     * Annule toutes les migrations exécutées.
     *
     * @param array<string, Migration> $migrations
     * @return list<string>
     */
    public function reset(array $migrations): array
    {
        $this->ensureMigrationsTableExists();

        $rows = $this->connection->select('SELECT name FROM ' . self::TABLE . ' ORDER BY id DESC');

        return $this->rollbackNames(array_column($rows, 'name'), $migrations);
    }

    /**
     * Annule tout (down) puis rejoue tout (up). Utile pour tester les down().
     *
     * @param array<string, Migration> $migrations
     * @return list<string> Migrations rejouées.
     */
    public function refresh(array $migrations): array
    {
        $this->reset($migrations);

        return $this->run($migrations);
    }

    /**
     * Supprime toutes les tables (sans passer par les down()) puis rejoue tout.
     * Fonctionne même si une migration down() est cassée ou manquante.
     *
     * @param array<string, Migration> $migrations
     * @return list<string>
     */
    public function fresh(array $migrations): array
    {
        $this->schema->dropAllTables();

        return $this->run($migrations);
    }

    // ------------------------------------------------------------------
    // Inspection
    // ------------------------------------------------------------------

    /**
     * Migrations pas encore exécutées, dans l'ordre fourni.
     *
     * @param array<string, Migration> $migrations
     * @return array<string, Migration>
     */
    public function pending(array $migrations): array
    {
        $ran = array_flip($this->getRanMigrations());

        return array_filter(
            $migrations,
            static fn(Migration $migration, string $name): bool => !isset($ran[$name]),
            ARRAY_FILTER_USE_BOTH
        );
    }

    public function hasPending(array $migrations): bool
    {
        return $this->pending($migrations) !== [];
    }

    /**
     * État de chaque migration connue (fournie ou déjà enregistrée en base).
     *
     * @param array<string, Migration> $migrations
     * @return list<array{name: string, ran: bool, batch: int|null}>
     */
    public function status(array $migrations): array
    {
        $this->ensureMigrationsTableExists();

        $batches = [];
        foreach ($this->connection->select('SELECT name, batch FROM ' . self::TABLE . ' ORDER BY id') as $row) {
            $batches[(string) $row['name']] = (int) $row['batch'];
        }

        $status = [];

        foreach (array_keys($migrations) as $name) {
            $status[] = [
                'name' => $name,
                'ran' => isset($batches[$name]),
                'batch' => $batches[$name] ?? null,
            ];
        }

        // Migrations en base dont le fichier/la classe n'est plus fourni.
        foreach ($batches as $name => $batch) {
            if (!isset($migrations[$name])) {
                $status[] = ['name' => $name, 'ran' => true, 'batch' => $batch];
            }
        }

        return $status;
    }

    /**
     * @return list<string> Dans l'ordre d'exécution.
     */
    public function getRanMigrations(): array
    {
        $this->ensureMigrationsTableExists();

        return array_column(
            $this->connection->select('SELECT name FROM ' . self::TABLE . ' ORDER BY id'),
            'name'
        );
    }

    public function getLastBatchNumber(): int
    {
        $this->ensureMigrationsTableExists();

        $row = $this->connection->selectOne('SELECT MAX(batch) AS max_batch FROM ' . self::TABLE);

        return (int) ($row['max_batch'] ?? 0);
    }

    /**
     * Mode explicite sur une seule table.
     *
     * @param (Closure(Blueprint): void)|null $add
     * @param (Closure(Blueprint): void)|null $modify
     * @param (Closure(Blueprint): void)|null $drop
     */
    public function alterTable(string $table, ?Closure $add = null, ?Closure $modify = null, ?Closure $drop = null): void
    {
        $this->emit('altering', $table);

        $this->atomically(function () use ($table, $add, $modify, $drop): void {
            $this->schema->alter($table, $add, $modify, $drop);
        });

        $this->emit('altered', $table);
    }

    /**
     * Mode différentiel : aligne la table sur la définition souhaitée.
     * $pretend = true : ne modifie rien, retourne seulement le rapport.
     *
     * @param Closure(Blueprint): void $desired
     * @return array{add: list<string>, change: array<string, list<string>>, drop: list<string>}
     */
    public function syncTable(string $table, Closure $desired, bool $dropMissing = false, bool $pretend = false): array
    {
        if ($pretend) {
            return $this->schema->diff($table, $desired, $dropMissing);
        }

        $this->emit('syncing', $table);

        $report = [];
        $this->atomically(function () use ($table, $desired, $dropMissing, &$report): void {
            $report = $this->schema->sync($table, $desired, $dropMissing);
        });

        $this->emit('synced', $table);

        return $report;
    }
    // ------------------------------------------------------------------
    // Interne
    // ------------------------------------------------------------------

    /**
     * @param list<string> $names Dans l'ordre d'annulation.
     * @param array<string, Migration> $migrations
     * @return list<string>
     */
    private function rollbackNames(array $names, array $migrations): array
    {
        $rolledBack = [];

        foreach ($names as $name) {
            if (!isset($migrations[$name])) {
                throw new RuntimeException(
                    "Impossible d'annuler la migration « {$name} » : elle n'est pas fournie au Migrator."
                );
            }

            $this->emit('rolling_back', $name);

            $this->atomically(function () use ($migrations, $name): void {
                $migrations[$name]->down($this->schema);
                $this->connection->delete('DELETE FROM ' . self::TABLE . ' WHERE name = ?', [$name]);
            });

            $this->emit('rolled_back', $name);
            $rolledBack[] = $name;
        }

        return $rolledBack;
    }

    /**
     * Enveloppe l'opération dans une transaction quand le moteur supporte le DDL
     * transactionnel (SQLite, PostgreSQL). MySQL/MariaDB valident implicitement
     * à chaque DDL : une transaction y serait trompeuse (et le commit échouerait).
     */
    private function atomically(Closure $callback): void
    {
        $driver = $this->connection->getPdo()->getAttribute(PDO::ATTR_DRIVER_NAME);

        if ($this->transactional && $driver !== 'mysql') {
            $this->connection->transaction($callback);

            return;
        }

        $callback();
    }

    private function recordMigration(string $name, int $batch): void
    {
        $this->connection->insert(
            'INSERT INTO ' . self::TABLE . ' (name, batch) VALUES (?, ?)',
            [$name, $batch]
        );
    }

    private function emit(string $event, string $name): void
    {
        if ($this->listener !== null) {
            ($this->listener)($event, $name);
        }
    }

    private function ensureMigrationsTableExists(): void
    {
        if (!$this->schema->hasTable(self::TABLE)) {
            $this->schema->create(self::TABLE, function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->integer('batch');
            });

            return;
        }

        if (!$this->schema->hasColumn(self::TABLE, 'batch')) {
            $this->schema->table(self::TABLE, function (Blueprint $table): void {
                $table->integer('batch')->default(1);
            });
        }
    }
}