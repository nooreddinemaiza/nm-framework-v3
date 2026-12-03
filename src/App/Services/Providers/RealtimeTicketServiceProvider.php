<?php

declare(strict_types=1);

namespace App\Services\Providers;

use Core\Container\AbstractServiceProvider;
use Core\Exceptions\Http\ServiceNotInstalledException;
use Core\Realtime\DatabaseEventLog;
use Core\Realtime\LogBroadcaster;
use Core\Security\RealtimeTicket;
use App\Services\WebsocketSettingsService;

final class RealtimeTicketServiceProvider extends AbstractServiceProvider
{
    protected bool $defer = false;

    /** @var string[] */
    protected array $provides = [
        RealtimeTicket::class,
        DatabaseEventLog::class,
        LogBroadcaster::class,
    ];
    public function register(): void
    {
        $this->registerService();
        $this->registerDbEventLog();
        $this->registerLogBroadcaster();
    }

    public function boot(): void
    {
        // Rien pour le moment.
    }
    private function registerService()
    {
        $this->container->singleton(RealtimeTicket::class, function () {
            $this->assertRealtimeAvailable();

            $ticket = new RealtimeTicket(
                $this->app()->environment()->get("REALTIME_TICKET_SECRET")
            );
            return $ticket;
        });

        $this->container->alias('realtimeTicket', RealtimeTicket::class);
    }
    private function registerLogBroadcaster()
    {
        $this->container->singleton(LogBroadcaster::class, function () {
            $this->assertRealtimeAvailable();
            $dbEventLog = $this->app()->get(DatabaseEventLog::class);
            $broadcaster = new LogBroadcaster($dbEventLog);
            return $broadcaster;
        });

        $this->container->alias('logCaster', LogBroadcaster::class);
    }
    private function registerDbEventLog()
    {
        $this->container->singleton(DatabaseEventLog::class, function () {
            $this->assertRealtimeAvailable();
            return new DatabaseEventLog($this->app()->get('connection')->connection());
        });

        $this->container->alias('dbEventLog', DatabaseEventLog::class);
    }

    private function assertRealtimeAvailable(): void
    {
        if (!(new WebsocketSettingsService($this->app()->environment()))->isAvailable()) {
            throw new ServiceNotInstalledException('Le service temps réel n’est pas activé ou correctement configuré.');
        }
    }
}