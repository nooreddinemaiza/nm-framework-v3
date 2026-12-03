<?php

declare(strict_types=1);

namespace App\Database;

use App\Models\Activity;
use App\Models\Notification;
use App\Models\User;
use Core\Database\Connection;
use Core\Database\ConnectionManager;
use Core\Database\Stats\Admin\StatsRegistry;
use Core\Database\Stats\Admin\StatsResource;
use Core\Database\Stats\Admin\StatsWidget;
use Core\Database\Stats\Granularity;
use Core\Database\Stats\Stats;
use Core\Database\Stats\StatsService;
use Core\Database\Schema\MySqlSchemaBuilder;
use Core\Database\Schema\PostgresSchemaBuilder;
use Core\Database\Schema\SchemaBuilderInterface;
use Core\Database\Schema\SqliteSchemaBuilder;
use PDO;
use RuntimeException;

final class StatsBootstrapper
{
    public function __invoke(): void
    {
        Stats::clear();
        if (!env('DB_ON')) {
            return;
        }

        if (function_exists('app') && method_exists(app(), 'cache')) {
            Stats::useCache(app()->cache());
        }

        $connection = app()->get(ConnectionManager::class)->connection();
        $schema = $this->schema($connection);
        $installations = new \App\Services\Installation\ServiceInstallationService($connection);
        $resources = [];

        if ($this->hasColumns($schema, User::getTable(), ['id', 'created_at', 'is_active'])) {
            Stats::define(User::class, static fn(StatsService $stats) => $stats
                ->dateColumn('created_at')
                ->cache(300)
                ->exclude([
                    'password',
                    'phone',
                    'last_login_ip',
                    'profile_image',
                    'remember_token',
                    'recovery_token',
                    'two_factor_secret',
                ])
                ->filterable(['is_active'])
                ->defaultPeriod('last_30_days'));

            $resources[] = StatsResource::make('users', User::class)
                ->label('Statistique utilisateur', 'Statistiques utilisateurs')
                ->widgets(
                    StatsWidget::kpi('total', 'Utilisateurs')->count(),
                    StatsWidget::kpi('active', 'Utilisateurs actifs')->count()->where('is_active', true)->compareToPrevious(),
                    StatsWidget::timeSeries('signups', 'Inscriptions')->count()->granularity(Granularity::Day),
                    StatsWidget::breakdown('by_status', 'Répartition par statut')
                        ->count()->groupBy('is_active')->labels([1 => 'Actif', 0 => 'Inactif']),
                );
        }

        if (
            $this->hasColumns($schema, Activity::getTable(), [
                'id',
                'created_at',
                'action',
                'ip_address',
                'user_id',
            ])
        ) {
            Stats::define(Activity::class, static fn(StatsService $stats) => $stats
                ->dateColumn('created_at')
                ->cache(120)
                ->exclude(['user_agent'])
                ->filterable(['action', 'user_id']));

            $resources[] = StatsResource::make('activity', Activity::class)
                ->label('Activité', 'Activités')
                ->widgets(
                    StatsWidget::timeSeries('per_hour', 'Activités dans le temps')
                        ->count()->granularity(Granularity::Hour),
                    StatsWidget::breakdown('top_actions', 'Actions les plus fréquentes')
                        ->count()->groupBy('action')->top(10)->withOthers(),
                    StatsWidget::breakdown('top_ips', 'Adresses IP actives')
                        ->countDistinct('user_id')->groupBy('ip_address')->top(10),
                );
        }

        if (
            $this->hasColumns($schema, Notification::getTable(), [
                'id',
                'created_at',
                'type',
                'sent_at',
            ])
        ) {
            Stats::define(Notification::class, static fn(StatsService $stats) => $stats
                ->dateColumn('created_at')
                ->cache(300)
                ->exclude(['data'])
                ->filterable(['type']));

            $resources[] = StatsResource::make('notifications', Notification::class)
                ->label('Notification', 'Notifications')
                ->widgets(
                    StatsWidget::breakdown('by_type', 'Notifications par type')->count()->groupBy('type'),
                    StatsWidget::kpi('sent', 'Notifications envoyées')
                        ->count()->filter('sent_at', 'not_null'),
                    StatsWidget::kpi('pending', 'Notifications en attente')
                        ->count()->filter('sent_at', 'null'),
                    StatsWidget::timeSeries('created', 'Notifications créées')
                        ->count()->granularity(Granularity::Day),
                );
        }
    }


    /**
     * @param list<string> $requiredTables
     */
    private function serviceIsFunctional(
        \App\Services\Installation\ServiceInstallationService $installations,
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
