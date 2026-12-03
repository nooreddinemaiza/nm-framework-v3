<?php

declare(strict_types=1);

namespace App\Services\Installation;

use Core\Database\Connection;
use Core\Database\Grammar\MySqlGrammar;
use Core\Database\Grammar\PostgresGrammar;
use Core\Database\Grammar\SqliteGrammar;
use Core\Database\Seeder;
use Core\Database\Schema\Migrator;
use Core\Database\Schema\MySqlSchemaBuilder;
use Core\Database\Schema\PostgresSchemaBuilder;
use Core\Database\Schema\SchemaBuilderInterface;
use Core\Database\Schema\SqliteSchemaBuilder;
use Core\Exceptions\Http\ServiceNotInstalledException;
use PDO;
use RuntimeException;

final class ServiceInstallationService
{
    private ?array $migrations = null;
    private ?SchemaBuilderInterface $schema = null;

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @return list<array{id: string, name: string, description: string, installed: bool, enabled: bool, complete: bool}>
     */
    public function services(): array
    {
        $ran = $this->ranMigrations();
        $services = [];

        foreach (InstallableServiceCatalog::all() as $id => $definition) {
            $migrationCount = count($definition['migrations']);
            $ranCount = count(array_intersect($definition['migrations'], $ran));
            $installed = $migrationCount === 0
                ? $this->enabledSetting($id) === true
                : $ranCount > 0;
            $complete = $ranCount === $migrationCount;

            $services[] = [
                'id' => $id,
                'name' => $definition['name'],
                'description' => $definition['description'],
                'installed' => $installed,
                'enabled' => $installed && $complete && $this->enabledValue($id, $complete),
                'complete' => $complete,
            ];
        }

        return $services;
    }

    public function isEnabled(string $serviceId): bool
    {
        $definition = $this->definition($serviceId);
        $ran = $this->ranMigrations();
        $ranCount = count(array_intersect($definition['migrations'], $ran));
        $complete = $ranCount === count($definition['migrations']);

        if ($definition['migrations'] === [] && $this->enabledSetting($serviceId) !== true) {
            return false;
        }

        return $complete && $this->enabledValue($serviceId, $complete);
    }

    public function isStorefrontEnabled(): bool
    {
        return $this->isEnabled('sales') && $this->isEnabled('products_inventory');
    }

    public function assertEnabled(string $serviceId): void
    {
        if (!$this->isEnabled($serviceId)) {
            $definition = $this->definition($serviceId);
            throw new ServiceNotInstalledException(
                "Le service « {$definition['name']} » n’est pas installé ou activé."
            );
        }
    }

    /**
     * Install or enable a service, or disable it while keeping/removing its data.
     *
     * @return array{id: string, name: string, description: string, installed: bool, enabled: bool, complete: bool}
     */
    public function update(string $serviceId, bool $enabled, bool $deleteData): array
    {
        $definition = $this->definition($serviceId);
        $migrations = $this->serviceMigrations($definition['migrations']);
        $schema = $this->schema();

        if ($enabled) {
            foreach ($definition['dependencies'] ?? [] as $dependency) {
                if (!$this->isEnabled($dependency)) {
                    $required = $this->definition($dependency);
                    throw new RuntimeException(
                        "Le service « {$definition['name']} » nécessite le service « {$required['name']} » installé et actif."
                    );
                }
            }
            if (!$schema->hasTable('migrations')) {
                throw new RuntimeException('Les migrations principales doivent être exécutées avant l’installation d’un service.');
            }

            if ($migrations !== []) {
                (new Migrator($this->connection, $schema))->run($migrations);
            }
            $this->runSeeders($definition['seeders']);
            $this->saveEnabled($serviceId, true);
        } else {
            if ($serviceId === 'online_payments' || $serviceId === 'sales') {
                $this->assertNoPendingOnlinePayments();
            }
            $dependents = [];
            foreach (InstallableServiceCatalog::all() as $candidateId => $candidate) {
                if (in_array($serviceId, $candidate['dependencies'] ?? [], true)
                    && $this->isEnabled($candidateId)) {
                    $dependents[] = $candidateId;
                }
            }

            if ($dependents !== []) {
                $this->assertNoActiveCashSessions();
                foreach ($dependents as $dependentId) {
                    $this->saveEnabled($dependentId, false);
                }
            } elseif ($serviceId === 'cash_register') {
                $this->assertNoActiveCashSessions();
            }

            if ($deleteData) {
                if ($migrations !== [] && $schema->hasTable('migrations')) {
                    (new Migrator($this->connection, $schema))->rollbackOnly($migrations);
                }
                $this->saveEnabled($serviceId, false);
            } else {
                $this->saveEnabled($serviceId, false);
            }
        }

        foreach ($this->services() as $service) {
            if ($service['id'] === $serviceId) {
                return $service;
            }
        }

        throw new RuntimeException('Le service demandé est introuvable.');
    }

    private function assertNoActiveCashSessions(): void
    {
        if (!$this->schema()->hasTable('cash_sessions')) {
            return;
        }

        if (\App\Models\CashSessionRecord::where('status', '=', 'open')->first() !== null) {
            throw new RuntimeException(
                'Fermez toutes les sessions de caisse avant de désactiver le service Caisse ou son service Vente.'
            );
        }
    }

    private function assertNoPendingOnlinePayments(): void
    {
        if (!$this->schema()->hasTable('online_payment_attempts')) {
            return;
        }

        if (\App\Models\OnlinePaymentAttemptRecord::query()
            ->whereIn('status', ['creating', 'awaiting', 'unknown', 'reconciliation_pending', 'manual_review'])
            ->first() !== null) {
            throw new RuntimeException(
                'Traitez ou rapprochez les paiements en ligne en attente avant de désactiver le service Paiement en ligne ou Ventes.'
            );
        }
        if (\App\Models\OnlinePaymentRefundRecord::where('status', '=', 'pending')->first() !== null) {
            throw new RuntimeException(
                'Traitez ou rapprochez les remboursements en ligne en attente avant de désactiver le service Paiement en ligne ou Ventes.'
            );
        }
    }

    /**
     * @return array{name: string, description: string, migrations: list<string>, seeders: list<class-string<Seeder>>, dependencies?: list<string>}
     */
    private function definition(string $serviceId): array
    {
        $definition = InstallableServiceCatalog::all()[$serviceId] ?? null;
        if ($definition === null) {
            throw new RuntimeException('Le service demandé n’est pas disponible.');
        }

        return $definition;
    }

    /**
     * @param list<class-string<Seeder>> $seeders
     */
    private function runSeeders(array $seeders): void
    {
        $driver = (string) $this->connection->getPdo()->getAttribute(PDO::ATTR_DRIVER_NAME);
        $grammar = match ($driver) {
            'mysql' => new MySqlGrammar(),
            'pgsql' => new PostgresGrammar(),
            'sqlite' => new SqliteGrammar(),
            default => throw new RuntimeException("Pilote de base de données non supporté : {$driver}"),
        };

        foreach ($seeders as $seederClass) {
            if (!class_exists($seederClass) || !is_subclass_of($seederClass, Seeder::class)) {
                throw new RuntimeException("Le seeder du service {$seederClass} est introuvable ou invalide.");
            }

            (new $seederClass($this->connection, $grammar))->run();
        }
    }

    /**
     * @param list<string> $names
     * @return array<string, \Core\Database\Schema\Migration>
     */
    private function serviceMigrations(array $names): array
    {
        $available = $this->migrations();
        $selected = [];

        foreach ($names as $name) {
            if (!isset($available[$name])) {
                throw new RuntimeException("La migration « {$name} » du service est introuvable.");
            }
            $selected[$name] = $available[$name];
        }

        return $selected;
    }

    /**
     * @return array<string, \Core\Database\Schema\Migration>
     */
    private function migrations(): array
    {
        if ($this->migrations === null) {
            $definitions = require dirname(__DIR__, 2) . '/Migrations/AddMigrationHere.php';
            $this->migrations = $definitions['migrations'] ?? [];
        }

        return $this->migrations;
    }

    /**
     * @return list<string>
     */
    private function ranMigrations(): array
    {
        $schema = $this->schema();
        if (!$schema->hasTable('migrations')) {
            return [];
        }

        return array_map(
            static fn(array $row): string => (string) $row['name'],
            $this->connection->select('SELECT name FROM migrations')
        );
    }

    private function enabledValue(string $serviceId, bool $complete): bool
    {
        if (!$this->schema()->hasTable('settings')) {
            return $complete;
        }

        $settingValue = $this->enabledSetting($serviceId);
        return $settingValue ?? $complete;
    }

    private function enabledSetting(string $serviceId): ?bool
    {
        if (!$this->schema()->hasTable('settings')) {
            return null;
        }

        $keyColumn = $this->quotedKeyColumn();
        $setting = $this->connection->selectOne(
            "SELECT value FROM settings WHERE {$keyColumn} = ?",
            ['service.' . $serviceId . '.enabled']
        );
        if ($setting === null) {
            return null;
        }

        return filter_var($setting['value'], FILTER_VALIDATE_BOOL);
    }

    private function saveEnabled(string $serviceId, bool $enabled): void
    {
        if (!$this->schema()->hasTable('settings')) {
            throw new RuntimeException('La table des paramètres est absente. Exécutez d’abord les migrations principales.');
        }

        $key = 'service.' . $serviceId . '.enabled';
        $now = date('Y-m-d H:i:s');
        $keyColumn = $this->quotedKeyColumn();
        $existing = $this->connection->selectOne("SELECT id FROM settings WHERE {$keyColumn} = ?", [$key]);

        if ($existing === null) {
            $this->connection->insert(
                "INSERT INTO settings ({$keyColumn}, value, type, created_at, updated_at) VALUES (?, ?, ?, ?, ?)",
                [$key, $enabled ? 'true' : 'false', 'boolean', $now, $now]
            );
            return;
        }

        $this->connection->update(
            "UPDATE settings SET value = ?, type = ?, updated_at = ? WHERE {$keyColumn} = ?",
            [$enabled ? 'true' : 'false', 'boolean', $now, $key]
        );
    }

    private function quotedKeyColumn(): string
    {
        return $this->connection->getPdo()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'
            ? '`key`'
            : '"key"';
    }

    private function schema(): SchemaBuilderInterface
    {
        if ($this->schema !== null) {
            return $this->schema;
        }

        $driver = $this->connection->getPdo()->getAttribute(PDO::ATTR_DRIVER_NAME);
        $this->schema = match ($driver) {
            'mysql' => new MySqlSchemaBuilder($this->connection),
            'pgsql' => new PostgresSchemaBuilder($this->connection),
            'sqlite' => new SqliteSchemaBuilder($this->connection),
            default => throw new RuntimeException("Pilote de base de données non supporté : {$driver}"),
        };

        return $this->schema;
    }
}
