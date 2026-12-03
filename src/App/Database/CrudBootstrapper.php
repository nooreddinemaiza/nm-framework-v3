<?php

declare(strict_types=1);

namespace App\Database;

use App\Models\Activity;
use App\Models\Notification;
use App\Models\User;
use App\Services\Installation\ServiceInstallationService;
use Core\Database\Connection;
use Core\Database\ConnectionManager;
use Core\Database\Crud\Admin\AdminField;
use Core\Database\Crud\Admin\AdminRegistry;
use Core\Database\Crud\Admin\AdminResource;
use Core\Database\Crud\Crud;
use Core\Database\Crud\CrudService;
use Core\Database\Schema\MySqlSchemaBuilder;
use Core\Database\Schema\PostgresSchemaBuilder;
use Core\Database\Schema\SchemaBuilderInterface;
use Core\Database\Schema\SqliteSchemaBuilder;
use PDO;
use RuntimeException;

final class CrudBootstrapper
{
    public function __invoke(): void
    {
        if (!env('DB_ON')) {
            return;
        }

        $connection = app()->get(ConnectionManager::class)->connection();
        $schema = $this->schema($connection);
        $installations = new ServiceInstallationService($connection);
        $resources = [];

        if ($this->hasColumns($schema, User::getTable(), ['id', 'name', 'username', 'email', 'is_active'])) {
            Crud::define(User::class, static fn(CrudService $crud) => $crud
                ->exclude([
                    'password',
                    'locked_until',
                    'phone',
                    'profile_image',
                    'email_verified_at',
                    'password_changed',
                    'can_recover',
                    'recovery_expires_at',
                    'two_factor_enabled',
                    'two_factor_method',
                    'last_login_at',
                    'last_login_ip',
                    'last_seen_at',
                    'force_logout_at',
                    'failed_login_attempts',
                    'last_failed_login_at',
                    'updated_at',
                    'deleted_at',
                    'is_system',
                ]));

            $resources[] = AdminResource::make('users', User::class)
                ->label('Utilisateur', 'Utilisateurs')
                ->fields(
                    AdminField::text('name', 'Nom'),
                    AdminField::text('username', 'Username'),
                    AdminField::email('email', 'E-mail'),
                    AdminField::boolean('is_active', 'Actif'),
                )
                ->configure(static fn(CrudService $crud) => $crud->perPage(20, 100))
                ->disable('create', 'update', 'delete');
        }

        if ($this->hasColumns($schema, Activity::getTable(), ['id', 'user_id', 'action', 'ip_address', 'user_agent'])) {
            $resources[] = AdminResource::make('activity', Activity::class)
                ->label('Activités', 'Journaux d\'activitées')
                ->fields(
                    AdminField::text('user_id', 'ID Utilisateur'),
                    AdminField::text('action', 'Message'),
                    AdminField::text('ip_address', 'Adresse IP'),
                    AdminField::text('user_agent', 'Navigateur'),
                )
                ->disable('create', 'update')
                ->enable('purge', 'forceDelete')
                ->configure(static fn(CrudService $crud) => $crud->perPage(20, 100));
        }

        if ($this->hasColumns($schema, Notification::getTable(), ['id', 'data', 'type', 'state'])) {
            $resources[] = AdminResource::make('notifications', Notification::class)
                ->label('Notifications', 'Notifications')
                ->fields(
                    AdminField::json('data', 'Données'),
                    AdminField::text('type', 'Type'),
                    AdminField::text('state', 'État'),
                )
                ->disable('create', 'update')
                ->enable('purge', 'forceDelete')
                ->configure(static fn(CrudService $crud) => $crud->perPage(20, 100));
        }
        if ($resources !== []) {
            AdminRegistry::register(...$resources);
        }
    }

    /**
     * @param list<string> $requiredTables
     */
    private function serviceIsFunctional(
        ServiceInstallationService $installations,
        SchemaBuilderInterface $schema,
        string $serviceId,
        array $requiredTables,
    ): bool {
        if (!$installations->isEnabled($serviceId)) {
            return false;
        }

        foreach ($requiredTables as $table) {
            if (!$schema->hasTable($table)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param list<string> $columns
     */
    private function hasColumns(SchemaBuilderInterface $schema, string $table, array $columns): bool
    {
        if (!$schema->hasTable($table)) {
            return false;
        }

        foreach ($columns as $column) {
            if (!$schema->hasColumn($table, $column)) {
                return false;
            }
        }

        return true;
    }

    private function schema(Connection $connection): SchemaBuilderInterface
    {
        $driver = $connection->getPdo()->getAttribute(PDO::ATTR_DRIVER_NAME);

        return match ($driver) {
            'mysql' => new MySqlSchemaBuilder($connection),
            'pgsql' => new PostgresSchemaBuilder($connection),
            'sqlite' => new SqliteSchemaBuilder($connection),
            default => throw new RuntimeException("Pilote de base de données non supporté : {$driver}"),
        };
    }
}
