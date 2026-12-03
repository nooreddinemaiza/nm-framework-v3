<?php

declare(strict_types=1);

namespace Core\Realtime;

use InvalidArgumentException;

/**
 * Broadcaster utilisable depuis N'IMPORTE quel processus (requête FPM, job de queue) :
 * il écrit dans le journal, que les serveurs SSE/WebSocket relisent.
 */
final class LogBroadcaster implements BroadcasterInterface
{
    public function __construct(private readonly EventLogInterface $log)
    {
    }

    public function publish(string $channel, string $payload): void
    {
        $this->log->append($channel, $payload);
    }

    public function publishMany(iterable $channels, string $payload): void
    {
        $unique = [];

        foreach ($channels as $channel) {
            if (!is_string($channel)) {
                throw new InvalidArgumentException('Chaque canal doit être une chaîne.');
            }

            $unique[$channel] = true;   // dédoublonnage
        }

        $events = [];

        foreach (array_keys($unique) as $channel) {
            $events[] = ['channel' => (string) $channel, 'payload' => $payload];
        }

        $this->log->appendMany($events);
    }

    public function publishBatch(iterable $messages): void
    {
        $this->log->appendMany($messages);
    }
}
