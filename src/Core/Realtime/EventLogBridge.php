<?php

declare(strict_types=1);

namespace Core\Realtime;

/**
 * Pont journal -> diffuseur local (ChannelHub). À brancher sur onTick du serveur WebSocket :
 *     onTick: fn () => $bridge->pump()
 * Démarre à la fin du journal : un redémarrage du serveur ne rejoue pas l'historique.
 */
final class EventLogBridge
{
    private int $cursor;

    /**
     * @param float $budgetSeconds Temps maximal passé à vider le journal à chaque tick : lors d'une
     *                             rafale (notification de masse), la boucle enchaîne les lots sans
     *                             jamais monopoliser le serveur plus longtemps.
     */
    public function __construct(
        private readonly EventLogInterface $log,
        private readonly BroadcasterInterface $target,
        private readonly int $batchSize = 200,
        private readonly float $budgetSeconds = 0.05,
    ) {
        $this->cursor = $log->latestId();
    }

    /** @return int Nombre d'événements diffusés. */
    public function pump(): int
    {
        $deadline = microtime(true) + $this->budgetSeconds;
        $total    = 0;

        do {
            $events = $this->log->since($this->cursor, $this->batchSize);

            foreach ($events as $event) {
                $this->cursor = $event['id'];
                $this->target->publish($event['channel'], $event['payload']);
            }

            $total += count($events);
        } while (count($events) >= $this->batchSize && microtime(true) < $deadline);

        return $total;
    }
}
