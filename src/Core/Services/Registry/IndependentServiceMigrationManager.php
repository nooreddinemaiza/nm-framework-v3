<?php

declare(strict_types=1);

namespace Core\Services\Registry;

use Core\Autoload\Psr4Autoloader;
use Core\Database\Connection;
use Core\Database\Grammar\GrammarInterface;
use Core\Database\Grammar\MySqlGrammar;
use Core\Database\Grammar\PostgresGrammar;
use Core\Database\Grammar\SqliteGrammar;
use Core\Database\Model;
use Core\Database\Seeder;
use Core\Database\Schema\Migration;
use Core\Database\Schema\Migrator;
use Core\Database\Schema\SchemaBuilderInterface;
use Core\Services\IndependentServiceDefinition;
use PDO;
use RuntimeException;

final class IndependentServiceMigrationManager
{
    /** @var array<string, array<string, Migration>> */
    private array $migrationCache = [];

    /** @var array<string, Psr4Autoloader> */
    private array $serviceAutoloaders = [];

    public function __construct(
        private readonly IndependentServiceManager $services,
        private readonly Connection $connection,
        private readonly SchemaBuilderInterface $schema,
    ) {
    }

    /**
     * @return array{migrations: list<string>, seeders: list<string>}
     */
    public function migrate(string $serviceId, bool $allowEnabled = false): array
    {
        $this->services->assertCanModify($serviceId, $allowEnabled);
        $migrations = $this->migrations($serviceId);
        $ranMigrations = [];
        if ($migrations !== []) {
            $this->assertMigrationTableExists();
            $ranMigrations = Model::withConnection(
                $this->connection,
                $this->grammar(),
                fn(): array => (new Migrator($this->connection, $this->schema))->run($migrations),
            );
        }

        return [
            'migrations' => $ranMigrations,
            'seeders' => $this->seed($serviceId, $allowEnabled),
        ];
    }

    /**
     * Run all declared service seeders. Seeders must be idempotent because they
     * are also run immediately before enabling a service.
     *
     * @return list<string>
     */
    public function seed(string $serviceId, bool $allowEnabled = false): array
    {
        $this->services->assertCanModify($serviceId, $allowEnabled);

        return $this->runSeeders($serviceId);
    }

    public function prepareForEnable(string $serviceId): void
    {
        $this->assertMigrationsComplete($serviceId);
        if (!$this->services->isEnabled($serviceId)) {
            $this->seed($serviceId);
        }
    }

    public function assertMigrationsComplete(string $serviceId): void
    {
        $migrations = $this->migrations($serviceId);
        if ($migrations === []) {
            return;
        }

        $this->assertMigrationTableExists();
        if ((new Migrator($this->connection, $this->schema))->hasPending($migrations)) {
            throw new RegistryException(
                "Le service [{$serviceId}] ne peut pas être activé : des migrations sont en attente. "
                . "Exécutez d’abord `php bin/console service:migrate {$serviceId}`."
            );
        }
    }

    /**
     * @return list<string>
     */
    public function rollback(string $serviceId): array
    {
        $this->services->assertCanModify($serviceId);
        $migrations = $this->migrations($serviceId);
        if ($migrations === []) {
            return [];
        }
        $this->assertMigrationTableExists();

        return Model::withConnection(
            $this->connection,
            $this->grammar(),
            fn(): array => (new Migrator($this->connection, $this->schema))->rollbackOnly($migrations),
        );
    }

    /**
     * @return array<string, Migration>
     */
    private function migrations(string $serviceId): array
    {
        if (isset($this->migrationCache[$serviceId])) {
            return $this->migrationCache[$serviceId];
        }
        $service = null;
        foreach ($this->services->installed() as $installed) {
            if ($installed->id === $serviceId) {
                $service = $installed;
                break;
            }
        }
        if ($service === null) {
            throw new RegistryException("Le service [{$serviceId}] n’est pas installé.");
        }
        if (!$service->components['migrations']) {
            return $this->migrationCache[$serviceId] = [];
        }

        $directory = $service->componentPath('migrations');
        if ($directory === null || !is_dir($directory) || is_link($directory)) {
            throw new RegistryException("Le répertoire des migrations du service [{$serviceId}] est invalide.");
        }
        $this->registerServiceAutoloader($service);
        $files = glob($directory . DIRECTORY_SEPARATOR . '*.php') ?: [];
        sort($files, SORT_STRING);
        $migrations = [];
        $seen = [];
        foreach ($files as $file) {
            if (is_link($file) || !is_file($file) || !is_readable($file)) {
                throw new RegistryException('Un fichier de migration indépendant est absent, illisible ou symbolique.');
            }
            $filename = basename($file);
            if (preg_match('/^([A-Za-z0-9][A-Za-z0-9_-]{0,119})\.php$/', $filename, $matches) !== 1) {
                throw new RegistryException("Le nom de migration [{$filename}] n’est pas valide.");
            }
            $normalized = strtolower($matches[1]);
            if (isset($seen[$normalized])) {
                throw new RegistryException("Le service [{$serviceId}] contient des noms de migration ambigus.");
            }
            $seen[$normalized] = true;

            $migration = require $file;
            if (!$migration instanceof Migration) {
                throw new RegistryException("Le fichier de migration [{$filename}] doit retourner une instance de Migration.");
            }
            $migrations['service_' . $serviceId . '_' . $matches[1]] = $migration;
        }

        return $this->migrationCache[$serviceId] = $migrations;
    }

    /**
     * @return list<string>
     */
    private function runSeeders(string $serviceId): array
    {
        $service = $this->service($serviceId);
        if (!$service->components['seeders']) {
            return [];
        }

        $directory = $service->componentPath('seeders');
        if ($directory === null || !is_dir($directory) || is_link($directory)) {
            throw new RegistryException("Le répertoire des seeders du service [{$serviceId}] est invalide.");
        }
        $this->registerServiceAutoloader($service);

        $files = glob($directory . DIRECTORY_SEPARATOR . '*.php') ?: [];
        sort($files, SORT_STRING);
        $seeders = [];
        $seen = [];
        foreach ($files as $file) {
            if (is_link($file) || !is_file($file) || !is_readable($file)) {
                throw new RegistryException('Un fichier de seeder indépendant est absent, illisible ou symbolique.');
            }
            $filename = basename($file);
            if (preg_match('/^([A-Za-z0-9][A-Za-z0-9_-]{0,119})\.php$/', $filename, $matches) !== 1) {
                throw new RegistryException("Le nom de seeder [{$filename}] n’est pas valide.");
            }
            $normalized = strtolower($matches[1]);
            if (isset($seen[$normalized])) {
                throw new RegistryException("Le service [{$serviceId}] contient des noms de seeder ambigus.");
            }
            $seen[$normalized] = true;

            $seederClass = require $file;
            if (!is_string($seederClass)
                || !str_starts_with($seederClass, $service->namespace . '\\')
                || !class_exists($seederClass)
                || !is_subclass_of($seederClass, Seeder::class)) {
                throw new RegistryException(
                    "Le fichier de seeder [{$filename}] doit retourner une classe Seeder du namespace du service."
                );
            }
            $seeders[$filename] = $seederClass;
        }
        if ($seeders === []) {
            return [];
        }

        $grammar = $this->grammar();

        return Model::withConnection(
            $this->connection,
            $grammar,
            fn(): array => $this->connection->transaction(function () use ($seeders, $grammar): array {
                foreach ($seeders as $filename => $seederClass) {
                    (new $seederClass($this->connection, $grammar))->run();
                }

                return array_keys($seeders);
            }),
        );
    }

    private function service(string $serviceId): IndependentServiceDefinition
    {
        foreach ($this->services->installed() as $service) {
            if ($service->id === $serviceId) {
                return $service;
            }
        }

        throw new RegistryException("Le service [{$serviceId}] n’est pas installé.");
    }

    private function grammar(): GrammarInterface
    {
        return match ($this->connection->getPdo()->getAttribute(PDO::ATTR_DRIVER_NAME)) {
            'mysql' => new MySqlGrammar(),
            'pgsql' => new PostgresGrammar(),
            'sqlite' => new SqliteGrammar(),
            default => throw new RuntimeException('Le pilote de base de données ne prend pas en charge les seeders de service.'),
        };
    }

    private function registerServiceAutoloader(IndependentServiceDefinition $service): void
    {
        if (isset($this->serviceAutoloaders[$service->id])) {
            return;
        }

        $autoloader = new Psr4Autoloader();
        $autoloader->addNamespace($service->namespace . '\\', $service->sourcePath);
        if (!$autoloader->register()) {
            throw new RegistryException("Impossible de charger les classes du service [{$service->id}].");
        }
        $this->serviceAutoloaders[$service->id] = $autoloader;
    }

    private function assertMigrationTableExists(): void
    {
        if (!$this->schema->hasTable('migrations')) {
            throw new RegistryException('Exécutez d’abord les migrations principales avant celles des services indépendants.');
        }
    }
}
