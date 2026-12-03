<?php

declare(strict_types=1);

namespace App\Services\Providers;

use App\Queue\Jobs\SendMailJob;
use Core\Config\Contracts\EnvironmentInterface;
use Core\Container\AbstractServiceProvider;
use Core\Database\ConnectionManager;
use Core\Queue\Drivers\DatabaseDriver;
use Core\Queue\Drivers\SyncDriver;
use Core\Queue\QueueManager;
use Core\Queue\Security\JobEnvelope;
use Core\Queue\Security\JobRegistry;
use Core\Queue\Security\PayloadSigner;
use RuntimeException;

final class QueueServiceProvider extends AbstractServiceProvider
{
    public function register(): void
    {
        $this->container->singleton(JobRegistry::class, static fn() => new JobRegistry([
            'send-email' => SendMailJob::class,
        ]));

        $this->container->singleton(JobEnvelope::class, function (): JobEnvelope {
            $environment = $this->get(EnvironmentInterface::class);
            $key = (string) $environment->get('QUEUE_SIGNING_KEY', '');
            if (strlen($key) < 32) {
                throw new RuntimeException('La clé de signature Queue est absente ou invalide; configurez le service Queue.');
            }

            return new JobEnvelope(
                $this->get(JobRegistry::class),
                new PayloadSigner($key),
            );
        });

        $this->container->singleton(QueueManager::class, function (): QueueManager {
            $environment = $this->get(EnvironmentInterface::class);
            if (!$environment->getBool('DB_ON', false)) {
                throw new RuntimeException('Le service Queue nécessite une base de données activée.');
            }

            $connection = $this->get(ConnectionManager::class)->connection();
            $envelope = $this->get(JobEnvelope::class);
            $manager = new QueueManager(
                (string) $environment->get('QUEUE_DRIVER', 'database'),
                $envelope,
            );
            $manager->registerDriver(
                'database',
                static fn() => new DatabaseDriver($connection->getPdo()),
            );
            $manager->registerDriver('sync', static fn() => new SyncDriver($envelope));

            return $manager;
        });
    }
}
