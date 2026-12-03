<?php

declare(strict_types=1);

namespace Core\Realtime;

use Closure;
use Core\Http\Sse\SseEvent;
use Core\Http\Sse\SseStreamInterface;

/**
 * Producteur SSE standard : relit le journal pour UN canal, avec rejeu via Last-Event-ID.
 *
 * L'autorisation d'accès au canal doit être vérifiée AVANT de créer la SseResponse.
 * Coût : une requête SQL par intervalle de scrutation et par client connecté.
 */
final class EventLogSseProducer
{
    /**
     * @return Closure(SseStreamInterface, ?string): void
     */
    public static function forChannel(
        EventLogInterface $log,
        string $channel,
        float $pollInterval = 1.0,
        int $batchSize = 100,
    ): Closure {
        ChannelName::assertValid($channel);

        return static function (SseStreamInterface $stream, ?string $lastEventId) use ($log, $channel, $pollInterval, $batchSize): void {
            // Last-Event-ID vient du client : on n'accepte qu'un entier positif raisonnable.
            $cursor = ($lastEventId !== null && preg_match('/^\d{1,18}$/D', $lastEventId) === 1)
                ? (int) $lastEventId
                : $log->latestId();

            while ($stream->isConnected()) {
                $events = $log->since($cursor, $batchSize, $channel);

                foreach ($events as $event) {
                    if (!$stream->send(new SseEvent($event['payload'], null, (string) $event['id']))) {
                        return;
                    }

                    $cursor = $event['id'];
                }

                if ($events === []) {
                    $stream->wait($pollInterval);
                }
            }
        };
    }
}
