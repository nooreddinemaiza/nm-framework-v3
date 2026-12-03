<?php

declare(strict_types=1);

namespace Core\Database\Programmability;

use Core\Database\Connection;
use Core\Database\EventManager;
use Core\Database\ProcedureManager;
use Core\Database\QueryException;
use InvalidArgumentException;
use OutOfBoundsException;
use Throwable;

final class Manager
{
    private ProcedureManager $procedures;
    private EventManager $events;

    public function __construct(private readonly Connection $connection)
    {
        $this->procedures = new ProcedureManager($connection);
        $this->events = new EventManager($connection);
    }

    public function isSupported(): bool
    {
        return $this->connection->getPdo()->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql';
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function procedures(): array
    {
        $this->ensureSupported();
        $rows = $this->connection->select(
            'SELECT ROUTINE_NAME AS name, CREATED AS created_at, LAST_ALTERED AS updated_at, '
            . 'SQL_DATA_ACCESS AS data_access, SECURITY_TYPE AS security_type, '
            . 'ROUTINE_COMMENT AS comment, ROUTINE_DEFINITION AS body, '
            . 'IS_DETERMINISTIC AS deterministic_flag '
            . 'FROM information_schema.ROUTINES '
            . "WHERE ROUTINE_SCHEMA = DATABASE() AND ROUTINE_TYPE = 'PROCEDURE' "
            . 'ORDER BY ROUTINE_NAME'
        );

        foreach ($rows as &$row) {
            $parameters = $this->procedureParameters((string) $row['name']);
            $row['parameters'] = $parameters;
            $row['signature'] = $this->procedureSignature($parameters);
            $row['status'] = 'AVAILABLE';
            $row['can_edit'] = is_string($row['body']);
            $row['can_execute'] = count(array_filter(
                $parameters,
                static fn(array $parameter): bool => $parameter['mode'] !== 'IN'
            )) === 0;
        }
        unset($row);

        return $rows;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function events(): array
    {
        $this->ensureSupported();

        return array_map(fn(array $event): array => [
            'name' => $event['EVENT_NAME'],
            'status' => $event['STATUS'],
            'type' => $event['EVENT_TYPE'],
            'execute_at' => $event['EXECUTE_AT'],
            'interval_value' => $event['INTERVAL_VALUE'],
            'interval_field' => $event['INTERVAL_FIELD'],
            'schedule' => $this->eventSchedule($event),
            'body' => $event['EVENT_DEFINITION'],
            'can_edit' => is_string($event['EVENT_DEFINITION'] ?? null),
            'last_executed' => $event['LAST_EXECUTED'],
        ], $this->events->list());
    }

    public function createProcedure(string $name, string $signature, string $body): void
    {
        $this->ensureSupported();
        $name = self::validateName($name);
        if ($this->procedures->exists($name)) {
            throw new InvalidArgumentException("La procédure « {$name} » existe déjà.");
        }

        $this->procedures->create($name, $signature, $body);
    }

    public function updateProcedure(string $name, string $signature, string $body): void
    {
        $this->ensureSupported();
        $name = self::validateName($name);
        $backup = $this->procedureBackup($name);
        if ($backup === null) {
            throw new OutOfBoundsException("La procédure « {$name} » n'existe pas.");
        }

        $temporaryName = self::temporaryName('validate_procedure');
        $this->procedures->create($temporaryName, $signature, $body);
        $this->procedures->drop($temporaryName);
        $this->procedures->drop($name);

        try {
            $this->procedures->create($name, $signature, $body);
        } catch (Throwable $exception) {
            try {
                $this->connection->statement($backup);
            } catch (Throwable $restoreException) {
                throw new QueryException(
                    "La modification a échoué et la procédure « {$name} » n'a pas pu être restaurée.",
                    previous: $restoreException,
                );
            }

            throw $exception;
        }
    }

    public function createEvent(string $name, string $schedule, string $body, bool $enabled): void
    {
        $this->ensureSupported();
        $name = self::validateName($name);
        if ($this->events->exists($name)) {
            throw new InvalidArgumentException("L'événement « {$name} » existe déjà.");
        }

        $this->events->create($name, $schedule, $body, $enabled);
    }

    public function updateEvent(string $name, string $schedule, string $body, bool $enabled): void
    {
        $this->ensureSupported();
        $name = self::validateName($name);
        if (!$this->events->exists($name)) {
            throw new OutOfBoundsException("L'événement « {$name} » n'existe pas.");
        }

        $temporaryName = self::temporaryName('validate_event');
        $this->events->create($temporaryName, $schedule, $body, false);
        $this->events->drop($temporaryName);
        $this->events->updateDefinition($name, $schedule, $body, $enabled);
    }

    public function eventSchedulerStatus(): string
    {
        $this->ensureSupported();
        $row = $this->connection->selectOne('SELECT @@GLOBAL.event_scheduler AS status');
        if ($row === null || !isset($row['status'])) {
            throw new QueryException('Impossible de lire l’état du planificateur MySQL.');
        }

        return strtoupper((string) $row['status']);
    }

    /**
     * @param array<string, mixed> $bindings Parameter values keyed by parameter name.
     * @return list<array<string, mixed>>
     */
    public function runProcedure(string $name, array $bindings): array
    {
        $this->ensureSupported();
        $name = self::validateName($name);
        if (!$this->procedures->exists($name)) {
            throw new OutOfBoundsException("La procédure « {$name} » n'existe pas.");
        }

        $parameters = $this->procedureParameters($name);
        if (array_filter($parameters, static fn(array $parameter): bool => $parameter['mode'] !== 'IN') !== []) {
            throw new InvalidArgumentException('Les procédures avec des paramètres OUT ou INOUT ne peuvent pas être exécutées depuis ce panneau.');
        }

        $expectedNames = array_column($parameters, 'name');
        $providedNames = array_keys($bindings);
        sort($expectedNames);
        sort($providedNames);
        if ($expectedNames !== $providedNames) {
            throw new InvalidArgumentException('Les valeurs fournies ne correspondent pas aux paramètres de la procédure.');
        }

        $values = [];
        foreach ($parameters as $parameter) {
            $value = $bindings[$parameter['name']];
            if (!is_scalar($value) && $value !== null) {
                throw new InvalidArgumentException('Chaque valeur de paramètre doit être un scalaire ou null.');
            }
            $values[] = $value;
        }

        return $this->procedures->call($name, $values);
    }

    public function dropProcedure(string $name): void
    {
        $this->ensureSupported();
        $name = self::validateName($name);
        if (!$this->procedures->exists($name)) {
            throw new OutOfBoundsException("La procédure « {$name} » n'existe pas.");
        }

        $this->procedures->drop($name);
    }

    public function setEventEnabled(string $name, bool $enabled): void
    {
        $this->ensureSupported();
        $name = self::validateName($name);
        if (!$this->events->exists($name)) {
            throw new OutOfBoundsException("L'événement « {$name} » n'existe pas.");
        }

        if ($enabled) {
            $this->events->enable($name);
        } else {
            $this->events->disable($name);
        }
    }

    public function dropEvent(string $name): void
    {
        $this->ensureSupported();
        $name = self::validateName($name);
        if (!$this->events->exists($name)) {
            throw new OutOfBoundsException("L'événement « {$name} » n'existe pas.");
        }

        $this->events->drop($name);
    }

    /**
     * @return list<array{name: string, mode: string, data_type: string}>
     */
    private function procedureParameters(string $name): array
    {
        return array_map(static fn(array $parameter): array => [
            'name' => (string) $parameter['PARAMETER_NAME'],
            'mode' => strtoupper((string) ($parameter['PARAMETER_MODE'] ?? 'IN')),
            'data_type' => (string) ($parameter['DTD_IDENTIFIER'] ?? $parameter['DATA_TYPE'] ?? 'text'),
        ], $this->connection->select(
            'SELECT PARAMETER_NAME, PARAMETER_MODE, DATA_TYPE, DTD_IDENTIFIER '
            . 'FROM information_schema.PARAMETERS '
            . 'WHERE SPECIFIC_SCHEMA = DATABASE() AND SPECIFIC_NAME = ? '
            . 'AND ORDINAL_POSITION IS NOT NULL ORDER BY ORDINAL_POSITION',
            [$name]
        ));
    }

    private function procedureBackup(string $name): ?string
    {
        $routine = $this->connection->selectOne('SHOW CREATE PROCEDURE `' . $name . '`');
        if ($routine === null) {
            return null;
        }

        $statement = $routine['Create Procedure'] ?? null;
        if (!is_string($statement) || $statement === '') {
            throw new QueryException("La définition de la procédure « {$name} » n'est pas accessible.");
        }

        return $statement;
    }

    /**
     * @param list<array{name: string, mode: string, data_type: string}> $parameters
     */
    private function procedureSignature(array $parameters): string
    {
        return implode(', ', array_map(
            static fn(array $parameter): string => $parameter['mode'] . ' '
                . '`' . str_replace('`', '``', $parameter['name']) . '` '
                . $parameter['data_type'],
            $parameters,
        ));
    }

    /**
     * @param array<string, mixed> $event
     */
    private function eventSchedule(array $event): string
    {
        if (!empty($event['EXECUTE_AT'])) {
            return 'AT ' . $this->sqlLiteral((string) $event['EXECUTE_AT']);
        }

        $schedule = 'EVERY ' . (string) ($event['INTERVAL_VALUE'] ?? '')
            . ' ' . (string) ($event['INTERVAL_FIELD'] ?? '');
        if (!empty($event['STARTS'])) {
            $schedule .= ' STARTS ' . $this->sqlLiteral((string) $event['STARTS']);
        }
        if (!empty($event['ENDS'])) {
            $schedule .= ' ENDS ' . $this->sqlLiteral((string) $event['ENDS']);
        }

        return trim($schedule);
    }

    private function sqlLiteral(string $value): string
    {
        $literal = $this->connection->getPdo()->quote($value);
        if ($literal === false) {
            throw new QueryException('Impossible de préparer la planification de l’événement.');
        }

        return $literal;
    }

    private static function temporaryName(string $prefix): string
    {
        return $prefix . '_' . bin2hex(random_bytes(8));
    }

    private function ensureSupported(): void
    {
        if (!$this->isSupported()) {
            throw new QueryException('La gestion des procédures et événements nécessite MySQL ou MariaDB.');
        }
    }

    private static function validateName(string $name): string
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name)) {
            throw new InvalidArgumentException('Nom de procédure ou événement invalide.');
        }

        return $name;
    }
}
