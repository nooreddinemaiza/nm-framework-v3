<?php

declare(strict_types=1);

namespace Core\Database;

use Closure;
use PDO;
use PDOException;
use PDOStatement;
use RuntimeException;
use Throwable;
use InvalidArgumentException;

final class Connection
{
    private ?PDO $pdo = null;

    /** @var list<array{savepoint: ?string, callback_count: int}> */
    private array $transactionFrames = [];
    /** @var list<Closure(): void> */
    private array $afterCommitCallbacks = [];
    private bool $transactionStateActive = false;
    private bool $transactionRollbackOnly = false;
    private int $savepointSequence = 0;
    private ?string $isolationLevel = null;

    /**
     * @param array<int, mixed> $options Options PDO additionnelles (fusionnées avec nos défauts).
     */
    public function __construct(
        private readonly string $dsn,
        private readonly ?string $username = null,
        private readonly ?string $password = null,
        private readonly array $options = [],
    ) {
    }

    public function getPdo(): PDO
    {
        return $this->pdo ??= $this->connect();
    }

    public function disconnect(): void
    {
        if ($this->pdo !== null && ($this->transactionStateActive || $this->pdo->inTransaction())) {
            throw new RuntimeException('Impossible de fermer une connexion avec une transaction active.');
        }

        $this->pdo = null;
    }

    /**
     * @param array<int|string, mixed> $bindings
     * @return array<int|string, mixed>
     */
    public static function normalizeBindings(array $bindings): array
    {
        foreach ($bindings as $key => $value) {
            if (is_bool($value)) {
                $bindings[$key] = (int) $value;
            }
        }

        return $bindings;
    }

    /**
     * @param array<int|string, mixed> $bindings
     * @return list<array<string, mixed>>
     */
    public function select(string $sql, array $bindings = []): array
    {
        /** @var list<array<string, mixed>> $rows */
        $rows = $this->run($sql, $bindings)->fetchAll();

        return $rows;
    }

    /**
     * @param array<int|string, mixed> $bindings
     * @return array<string, mixed>|null
     */
    public function selectOne(string $sql, array $bindings = []): ?array
    {
        $row = $this->run($sql, $bindings)->fetch();

        return $row === false ? null : $row;
    }

    /**
     * @param array<int|string, mixed> $bindings
     */
    public function statement(string $sql, array $bindings = []): bool
    {
        $this->run($sql, $bindings);

        return true;
    }

    /**
     * @param array<int|string, mixed> $bindings
     */
    public function insert(string $sql, array $bindings = []): bool
    {
        return $this->statement($sql, $bindings);
    }

    /**
     * @param array<int|string, mixed> $bindings
     */
    public function update(string $sql, array $bindings = []): int
    {
        return $this->run($sql, $bindings)->rowCount();
    }

    /**
     * @param array<int|string, mixed> $bindings
     */
    public function delete(string $sql, array $bindings = []): int
    {
        return $this->run($sql, $bindings)->rowCount();
    }

    public function lastInsertId(): string
    {
        return $this->getPdo()->lastInsertId();
    }

    public function setIsolationLevel(string $level): void
    {
        $normalized = strtoupper(trim($level));
        if (!in_array($normalized, [
            'READ UNCOMMITTED',
            'READ COMMITTED',
            'REPEATABLE READ',
            'SERIALIZABLE',
        ], true)) {
            throw new InvalidArgumentException('Invalid transaction isolation level.');
        }

        if ($this->getPdo()->inTransaction()) {
            throw new RuntimeException('The isolation level must be set before the transaction begins.');
        }

        $this->isolationLevel = $normalized;
    }

    public function getIsolationLevel(): ?string
    {
        return $this->isolationLevel;
    }

    public function beginTransaction(): void
    {
        $pdo = $this->getPdo();
        $this->synchronizeTransactionState($pdo);

        if ($pdo->inTransaction()) {
            return;
        }

        $this->startRootTransaction($pdo);
    }

    public function commit(): void
    {
        $pdo = $this->getPdo();
        $this->synchronizeTransactionState($pdo);

        if (!$pdo->inTransaction()) {
            return;
        }

        if ($this->transactionFrames !== []) {
            $frame = $this->transactionFrames[array_key_last($this->transactionFrames)];

            if ($frame['savepoint'] !== null) {
                $pdo->exec('RELEASE SAVEPOINT ' . $frame['savepoint']);
                array_pop($this->transactionFrames);

                return;
            }
        }

        if ($this->transactionRollbackOnly) {
            $pdo->rollBack();
            $this->clearTransactionState();

            throw new TransactionRollbackOnlyException(
                'The transaction was marked rollback-only and has been rolled back.'
            );
        }

        $pdo->commit();
        $callbacks = $this->afterCommitCallbacks;
        $this->clearTransactionState();
        $this->runAfterCommitCallbacks($callbacks);
    }

    public function rollBack(): void
    {
        $pdo = $this->getPdo();
        $this->synchronizeTransactionState($pdo);

        if (!$pdo->inTransaction()) {
            return;
        }

        if ($this->transactionFrames !== []) {
            $frame = $this->transactionFrames[array_key_last($this->transactionFrames)];

            if ($frame['savepoint'] !== null) {
                $this->transactionRollbackOnly = true;
                $pdo->exec('ROLLBACK TO SAVEPOINT ' . $frame['savepoint']);
                $pdo->exec('RELEASE SAVEPOINT ' . $frame['savepoint']);
                array_pop($this->transactionFrames);
                $this->afterCommitCallbacks = array_slice(
                    $this->afterCommitCallbacks,
                    0,
                    $frame['callback_count']
                );

                return;
            }
        }

        $pdo->rollBack();
        $this->clearTransactionState();
    }

    public function inTransaction(): bool
    {
        return $this->getPdo()->inTransaction();
    }

    public function isRollbackOnly(): bool
    {
        return $this->transactionStateActive && $this->transactionRollbackOnly;
    }

    public function markRollbackOnly(): void
    {
        $pdo = $this->getPdo();
        $this->synchronizeTransactionState($pdo);

        if (!$pdo->inTransaction()) {
            throw new RuntimeException('Cannot mark a transaction rollback-only when none is active.');
        }

        $this->initializeExternalTransactionState();
        $this->transactionRollbackOnly = true;
    }

    /**
     * Runs the callback after the outermost transaction commits. If no
     * transaction is active, the callback runs immediately.
     */
    public function afterCommit(Closure $callback): void
    {
        $pdo = $this->getPdo();
        $this->synchronizeTransactionState($pdo);

        if (!$pdo->inTransaction()) {
            $callback();

            return;
        }

        $this->initializeExternalTransactionState();
        $this->afterCommitCallbacks[] = $callback;
    }

    /**
     * Exécute le callback dans une transaction. Une transaction imbriquée
     * utilise un savepoint et ne valide jamais la transaction englobante.
     */
    public function transaction(Closure $callback, ?string $isolationLevel = null): mixed
    {
        if ($isolationLevel !== null) {
            $this->setIsolationLevel($isolationLevel);
        }

        $this->beginTransactionScope();
        $scopeDepth = count($this->transactionFrames);

        try {
            $result = $callback($this);

            if (count($this->transactionFrames) !== $scopeDepth) {
                if (count($this->transactionFrames) < $scopeDepth && $this->getPdo()->inTransaction()) {
                    $this->markRollbackOnly();
                }

                throw new RuntimeException(
                    'The transaction callback changed the transaction nesting level unexpectedly.'
                );
            }

            $this->commit();

            return $result;
        } catch (Throwable $e) {
            while (
                $this->getPdo()->inTransaction()
                && count($this->transactionFrames) >= $scopeDepth
            ) {
                $this->rollBack();
            }

            throw $e;
        }
    }

    private function initializeExternalTransactionState(): void
    {
        if ($this->transactionStateActive) {
            return;
        }

        $this->transactionStateActive = true;
        $this->transactionRollbackOnly = false;
        $this->afterCommitCallbacks = [];
    }

    private function beginTransactionScope(): void
    {
        $pdo = $this->getPdo();
        $this->synchronizeTransactionState($pdo);

        if (!$pdo->inTransaction()) {
            $this->startRootTransaction($pdo);

            return;
        }

        $this->initializeExternalTransactionState();
        $savepoint = $this->createSavepoint($pdo);
        $this->transactionFrames[] = [
            'savepoint' => $savepoint,
            'callback_count' => count($this->afterCommitCallbacks),
        ];
    }

    private function startRootTransaction(PDO $pdo): void
    {
        $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $isolationLevel = $this->isolationLevel;
        $this->isolationLevel = null;

        try {
            if ($isolationLevel !== null && $driver === 'sqlite') {
                throw new RuntimeException('SQLite does not support configurable SQL transaction isolation levels.');
            }
            if ($isolationLevel !== null && $driver === 'mysql') {
                $pdo->exec('SET TRANSACTION ISOLATION LEVEL ' . $isolationLevel);
            }
            $pdo->beginTransaction();
            if ($isolationLevel !== null && $driver === 'pgsql') {
                $pdo->exec('SET TRANSACTION ISOLATION LEVEL ' . $isolationLevel);
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
        $this->transactionStateActive = true;
        $this->transactionRollbackOnly = false;
        $this->afterCommitCallbacks = [];
        $this->transactionFrames[] = [
            'savepoint' => null,
            'callback_count' => 0,
        ];
    }

    private function synchronizeTransactionState(PDO $pdo): void
    {
        if ($this->transactionStateActive && !$pdo->inTransaction()) {
            $transactionStateWasBypassed = $this->transactionFrames !== []
                || $this->afterCommitCallbacks !== []
                || $this->transactionRollbackOnly;
            $this->clearTransactionState();

            if ($transactionStateWasBypassed) {
                throw new RuntimeException(
                    'The database transaction ended outside the Connection transaction manager; '
                    . 'rollback-only state or after-commit callbacks could not be applied.'
                );
            }
        }
    }

    private function createSavepoint(PDO $pdo): string
    {
        $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if (!in_array($driver, ['mysql', 'pgsql', 'sqlite'], true)) {
            throw new RuntimeException(
                "Nested transactions are not supported for the [{$driver}] database driver."
            );
        }

        $name = 'framework_sp_' . ++$this->savepointSequence;
        $pdo->exec('SAVEPOINT ' . $name);

        return $name;
    }

    private function clearTransactionState(): void
    {
        $this->transactionFrames = [];
        $this->afterCommitCallbacks = [];
        $this->transactionStateActive = false;
        $this->transactionRollbackOnly = false;
        $this->isolationLevel = null;
    }

    /**
     * @param list<Closure(): void> $callbacks
     */
    private function runAfterCommitCallbacks(array $callbacks): void
    {
        $firstFailure = null;

        foreach ($callbacks as $callback) {
            try {
                $callback();
            } catch (Throwable $e) {
                $firstFailure ??= $e;
            }
        }

        if ($firstFailure !== null) {
            throw new AfterCommitCallbackException(
                'The transaction committed, but an after-commit callback failed.',
                previous: $firstFailure
            );
        }
    }

    /**
     * Exécute une procédure stockée avec des arguments liés.
     *
     * Les procédures sont disponibles sur MySQL/MariaDB et PostgreSQL.
     * SQLite ne fournit pas de procédures stockées.
     *
     * @param array<int|string, mixed> $bindings
     * @return list<array<string, mixed>>
     */
    public function callProcedure(string $name, array $bindings = []): array
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*(?:\.[A-Za-z_][A-Za-z0-9_]*)?$/', $name)) {
            throw new InvalidArgumentException("Invalid stored procedure name: {$name}");
        }

        if (str_starts_with(strtolower($this->dsn), 'sqlite:')) {
            throw new QueryException('Stored procedures are not supported by SQLite.');
        }

        $placeholders = implode(', ', array_fill(0, count($bindings), '?'));

        try {
            // The identifier is strictly validated above, so it can be used
            // without dialect-specific quoting (MySQL and PostgreSQL differ).
            $statement = $this->getPdo()->prepare("CALL {$name}({$placeholders})");
            $statement->execute(self::normalizeBindings(array_values($bindings)));

            /** @var list<array<string, mixed>> $rows */
            $rows = $statement->fetchAll();
            while ($statement->nextRowset()) {
                while ($statement->fetch() !== false) {
                }
            }

            return $rows;
        } catch (PDOException $e) {
            throw new QueryException(
                "Stored procedure execution failed: {$e->getMessage()}",
                previous: $e
            );
        }
    }

    private function connect(): PDO
    {
        try {
            $pdo = new PDO($this->dsn, $this->username, $this->password, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                ...$this->options,
            ]);

            if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
                $pdo->exec('PRAGMA foreign_keys = ON');
            }

            return $pdo;
        } catch (PDOException $e) {
            throw new QueryException(
                "Impossible de se connecter à la base de données : {$e->getMessage()}",
                previous: $e
            );
        }
    }

    /**
     * @param array<int|string, mixed> $bindings
     */
    private function run(string $sql, array $bindings): PDOStatement
    {
        try {
            $statement = $this->getPdo()->prepare($sql);
            $statement->execute(self::normalizeBindings($bindings));

            return $statement;
        } catch (PDOException $e) {
            throw new QueryException(
                "Erreur SQL : {$e->getMessage()} — Requête : {$sql}",
                previous: $e
            );
        }
    }
}
