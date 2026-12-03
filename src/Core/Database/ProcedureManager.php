<?php

declare(strict_types=1);

namespace Core\Database;

use InvalidArgumentException;

final class ProcedureManager
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Creates a procedure. The signature and body are migration-level SQL,
     * not user input; values for execution must be passed to call().
     */
    public function create(string $name, string $signature, string $body): void
    {
        $this->ensureSupported();
        $name = self::validateName($name);
        $signature = self::validateFragment($signature, 'procedure signature');
        $body = self::validateBody($body);

        $this->connection->statement(
            "CREATE PROCEDURE {$name} ({$signature}) {$body}"
        );
    }

    public function drop(string $name): void
    {
        $this->ensureSupported();
        $this->connection->statement('DROP PROCEDURE ' . self::validateName($name));
    }

    public function dropIfExists(string $name): void
    {
        $this->ensureSupported();
        $this->connection->statement('DROP PROCEDURE IF EXISTS ' . self::validateName($name));
    }

    public function exists(string $name): bool
    {
        $this->ensureSupported();
        $name = self::validateName($name);

        return $this->connection->selectOne(
            'SELECT ROUTINE_NAME FROM information_schema.ROUTINES '
            . 'WHERE ROUTINE_SCHEMA = DATABASE() AND ROUTINE_NAME = ? '
            . "AND ROUTINE_TYPE = 'PROCEDURE'",
            [$name]
        ) !== null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function list(): array
    {
        $this->ensureSupported();

        return $this->connection->select(
            'SELECT ROUTINE_NAME, CREATED, LAST_ALTERED '
            . 'FROM information_schema.ROUTINES '
            . "WHERE ROUTINE_SCHEMA = DATABASE() AND ROUTINE_TYPE = 'PROCEDURE' "
            . 'ORDER BY ROUTINE_NAME'
        );
    }

    /**
     * @param array<int|string, mixed> $bindings
     * @return list<array<string, mixed>>
     */
    public function call(string $name, array $bindings = []): array
    {
        return $this->connection->callProcedure(self::validateName($name), $bindings);
    }

    private function ensureSupported(): void
    {
        if ($this->connection->getPdo()->getAttribute(\PDO::ATTR_DRIVER_NAME) !== 'mysql') {
            throw new QueryException('Stored procedure management requires MySQL or MariaDB.');
        }
    }

    private static function validateName(string $name): string
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name)) {
            throw new InvalidArgumentException("Invalid procedure name: {$name}");
        }

        return $name;
    }

    private static function validateFragment(string $value, string $label): string
    {
        $value = trim($value);
        if ($value !== '' && preg_match('/;|--|\/\*|\*\/|#[^\r\n]*/', $value)) {
            throw new InvalidArgumentException("Invalid {$label}.");
        }

        return $value;
    }

    private static function validateBody(string $body): string
    {
        $body = trim($body);
        if ($body === '' || preg_match('/--|\/\*|\*\/|#[^\r\n]*/', $body)) {
            throw new InvalidArgumentException('Invalid procedure body.');
        }

        return $body;
    }
}
