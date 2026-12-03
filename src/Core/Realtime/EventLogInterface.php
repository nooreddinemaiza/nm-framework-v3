<?php

declare(strict_types=1);

namespace Core\Realtime;

/**
 * Journal d'événements append-only, partagé entre processus (FPM, workers de queue,
 * serveur WebSocket). L'id croissant sert à la fois de curseur pour le pont WebSocket
 * et de Last-Event-ID pour le rejeu SSE.
 */
interface EventLogInterface
{
    public function append(string $channel, string $payload): void;

    /**
     * Ajoute plusieurs événements avec un minimum de requêtes (INSERT multi-lignes).
     * L'ordre d'entrée est conservé dans l'ordre des ids. Validation complète avant écriture.
     *
     * @param iterable<array{channel: string, payload: string}> $events
     */
    public function appendMany(iterable $events): void;

    /**
     * @return list<array{id: int, channel: string, payload: string}> par id croissant
     */
    public function since(int $afterId, int $limit = 100, ?string $channel = null): array;

    public function latestId(): int;

    /** Supprime les événements plus vieux que $seconds. */
    public function purge(int $seconds): void;
}
