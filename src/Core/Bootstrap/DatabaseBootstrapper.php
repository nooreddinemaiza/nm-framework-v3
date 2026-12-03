<?php

declare(strict_types=1);

namespace Core\Bootstrap;

use Core\Container\ContainerInterface;
use Core\Database\Connection;
use Core\Database\ConnectionManager;
use Core\Database\EventManager;
use Core\Database\Grammar\GrammarInterface;
use Core\Database\Grammar\MySqlGrammar;
use Core\Database\Grammar\SqliteGrammar;
use Core\Database\Model;
use Core\Database\ProcedureManager;
use Core\Database\QueryBuilder;
use Core\Filesystem\FileInterface;
use InvalidArgumentException;

final class DatabaseBootstrapper
{
    public function __invoke(ContainerInterface $container): void
    {

        if (!env('DB_ON')) {
            return;
        }
        $driver = env('DB_DRIVER', 'mysql');

        $container->singleton(ConnectionManager::class, function () use ($driver) {

            $manager = new ConnectionManager($driver);

            $manager->extend($driver, function () use ($driver) {
                return new Connection(
                    dsn: $this->buildDsn($driver),
                    username: env('DB_USERNAME'),
                    password: env('DB_PASSWORD'),
                );
            });
            return $manager;
        });

        $container->alias('connection', ConnectionManager::class);

        $container->singleton(ProcedureManager::class, function () use ($container) {
            return new ProcedureManager(
                $container->get(ConnectionManager::class)->connection()
            );
        });
        $container->alias('procedures', ProcedureManager::class);

        $container->singleton(EventManager::class, function () use ($container) {
            return new EventManager(
                $container->get(ConnectionManager::class)->connection()
            );
        });
        $container->alias('events', EventManager::class);

        $container->singleton(QueryBuilder::class, function () use ($container, $driver) {
            $connection = $container->get(ConnectionManager::class)->connection();
            $grammar = $this->makeGrammar($driver);
            $builder = new QueryBuilder($connection, $grammar);
            return $builder;
        });
        Model::setConnection(
            $container->get(ConnectionManager::class)->connection(),
            $this->makeGrammar($driver),
        );
        $container->alias('query', QueryBuilder::class);
    }
    private function buildDsn(string $driver): string
    {
        return match ($driver) {
            'sqlite' => 'sqlite:' . app()->get(FileInterface::class)->getPath('config', 'db.sqlite'),
            'pgsql' => sprintf(
                'pgsql:host=%s;port=%s;dbname=%s',
                env('DB_HOST', '127.0.0.1'),
                env('DB_PORT', '5432'),
                env('DB_DATABASE', ''),
            ),
            'mysql' => sprintf(
                'mysql:host=%s;port=%s;dbname=%s;charset=%s',
                env('DB_HOST', '127.0.0.1'),
                env('DB_PORT', '3306'),
                env('DB_DATABASE', ''),
                env('DB_CHARSET', 'utf8mb4'),
            ),
            default => throw new InvalidArgumentException("Driver DB non supporté : [{$driver}]"),
        };
    }
    private function makeGrammar(string $driver): GrammarInterface
    {
        return match ($driver) {
            'sqlite' => new SqliteGrammar(),
            'mysql' => new MySqlGrammar(),
            default => throw new InvalidArgumentException("Aucun grammar disponible pour le driver [{$driver}]"),
        };
    }
}
