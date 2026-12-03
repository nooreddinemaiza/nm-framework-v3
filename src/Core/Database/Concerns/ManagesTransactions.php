<?php

namespace Core\Database\Concerns;

use Core\Database\AfterCommitCallbackException;
use Core\Database\TransactionRollbackOnlyException;
use Closure;
use Throwable;

/**
 * Transaction helpers for query builders, delegated to the owning Connection.
 */
trait ManagesTransactions
{
    /**
     * Exécute un callback dans une transaction ou un savepoint imbriqué.
     */
    public function transaction(callable $callback, int $attempts = 1, ?string $isolationLevel = null)
    {
        $ownsTransaction = !$this->connection->inTransaction();

        for ($currentAttempt = 1; $currentAttempt <= $attempts; $currentAttempt++) {
            try {
                return $this->connection->transaction(fn () => $callback($this), $isolationLevel);
            } catch (Throwable $e) {
                if (
                    !$ownsTransaction
                    || $currentAttempt >= $attempts
                    || $e instanceof AfterCommitCallbackException
                    || $e instanceof TransactionRollbackOnlyException
                ) {
                    throw $e;
                }

                usleep(100000 * $currentAttempt);
            }
        }
    }

    public function isolationLevel(string $level): self
    {
        $this->connection->setIsolationLevel($level);
        return $this;
    }

    public function afterCommit(Closure $callback): self
    {
        $this->connection->afterCommit($callback);
        return $this;
    }

    /**
     * Transaction avec gestion automatique des erreurs
     */
    public function transactionOrThrow(callable $callback)
    {
        return $this->transaction($callback, 1);
    }

    /**
     * Démarre une transaction manuellement
     */
    public function beginTransaction(): void
    {
        $this->connection->beginTransaction();
    }

    /**
     * Commit une transaction
     */
    public function commit(): void
    {
        $this->connection->commit();
    }

    /**
     * Rollback une transaction
     */
    public function rollback(): void
    {
        $this->connection->rollBack();
    }

    /**
     * Exécute plusieurs requêtes dans une transaction
     */
    public function bulkTransaction(array $queries): bool
    {
        return $this->transaction(function() use ($queries) {
            foreach ($queries as $query) {
                if (is_callable($query)) {
                    $query($this);
                }
            }
            return true;
        });
    }

    /**
     * Vérifie si une transaction est active
     */
    public function inTransaction(): bool
    {
        return $this->connection->getPdo()->inTransaction();
    }

    /**
     * Savepoint (pour transactions imbriquées)
     */
    public function savepoint(string $name): void
    {
        $this->assertValidSavepointName($name);
        $this->connection->getPdo()->exec("SAVEPOINT $name");
    }

    /**
     * Rollback to savepoint
     */
    public function rollbackToSavepoint(string $name): void
    {
        $this->assertValidSavepointName($name);
        $this->connection->getPdo()->exec("ROLLBACK TO SAVEPOINT $name");
    }

    /**
     * Release savepoint
     */
    public function releaseSavepoint(string $name): void
    {
        $this->assertValidSavepointName($name);
        $this->connection->getPdo()->exec("RELEASE SAVEPOINT $name");
    }

    private function assertValidSavepointName(string $name): void
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $name)) {
            throw new \InvalidArgumentException('Invalid savepoint name.');
        }
    }
}