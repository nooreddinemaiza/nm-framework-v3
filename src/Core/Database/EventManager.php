<?php

declare(strict_types=1);

namespace Core\Database;

use InvalidArgumentException;

final class EventManager
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Creates a MySQL event. $schedule is an ON SCHEDULE fragment such as
     * "EVERY 1 HOUR" or "AT CURRENT_TIMESTAMP + INTERVAL 1 DAY".
     * The body is trusted migration-level SQL.
     */
    public function create(
        string $name,
        string $schedule,
        string $body,
        bool $enabled = true,
    ): void {
        $this->ensureSupported();
        $name = self::validateName($name);
        $schedule = self::validateSchedule($schedule);
        $body = self::validateBody($body);
        $status = $enabled ? 'ENABLE' : 'DISABLE';

        $this->connection->statement(
            "CREATE EVENT {$name} ON SCHEDULE {$schedule} ON COMPLETION PRESERVE "
            . "{$status} DO {$body}"
        );
    }

    public function enable(string $name): void
    {
        $this->alter($name, 'ENABLE');
    }

    public function disable(string $name): void
    {
        $this->alter($name, 'DISABLE');
    }

    public function updateDefinition(string $name, string $schedule, string $body, bool $enabled): void
    {
        $this->ensureSupported();
        $name = self::validateName($name);
        $schedule = self::validateSchedule($schedule);
        $body = self::validateBody($body);
        $status = $enabled ? 'ENABLE' : 'DISABLE';

        $this->connection->statement(
            "ALTER EVENT {$name} ON SCHEDULE {$schedule} ON COMPLETION PRESERVE "
            . "{$status} DO {$body}"
        );
    }

    public function drop(string $name): void
    {
        $this->ensureSupported();
        $this->connection->statement('DROP EVENT ' . self::validateName($name));
    }

    public function dropIfExists(string $name): void
    {
        $this->ensureSupported();
        $this->connection->statement('DROP EVENT IF EXISTS ' . self::validateName($name));
    }

    public function exists(string $name): bool
    {
        $this->ensureSupported();

        return $this->connection->selectOne(
            'SELECT EVENT_NAME FROM information_schema.EVENTS '
            . 'WHERE EVENT_SCHEMA = DATABASE() AND EVENT_NAME = ?',
            [self::validateName($name)]
        ) !== null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function list(): array
    {
        $this->ensureSupported();

        return $this->connection->select(
            'SELECT EVENT_NAME, STATUS, EVENT_TYPE, EXECUTE_AT, INTERVAL_VALUE, '
            . 'INTERVAL_FIELD, STARTS, ENDS, EVENT_DEFINITION, LAST_EXECUTED '
            . 'FROM information_schema.EVENTS '
            . 'WHERE EVENT_SCHEMA = DATABASE() ORDER BY EVENT_NAME'
        );
    }

    private function alter(string $name, string $status): void
    {
        $this->ensureSupported();
        $this->connection->statement(
            'ALTER EVENT ' . self::validateName($name) . ' ' . $status
        );
    }

    private function ensureSupported(): void
    {
        if ($this->connection->getPdo()->getAttribute(\PDO::ATTR_DRIVER_NAME) !== 'mysql') {
            throw new QueryException('Event management requires MySQL or MariaDB.');
        }
    }

    private static function validateName(string $name): string
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name)) {
            throw new InvalidArgumentException("Invalid event name: {$name}");
        }

        return $name;
    }

    private static function validateSchedule(string $schedule): string
    {
        $schedule = trim($schedule);
        if (
            $schedule === ''
            || preg_match('/;|--|\/\*|\*\/|#[^\r\n]*/', $schedule)
            || !preg_match('/^(?:EVERY|AT)\b/i', $schedule)
        ) {
            throw new InvalidArgumentException('Invalid event schedule.');
        }

        return $schedule;
    }

    private static function validateBody(string $body): string
    {
        $body = trim($body);
        if ($body === '' || preg_match('/--|\/\*|\*\/|#[^\r\n]*/', $body)) {
            throw new InvalidArgumentException('Invalid event body.');
        }

        return $body;
    }
}
