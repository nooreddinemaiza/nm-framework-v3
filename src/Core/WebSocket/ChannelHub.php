<?php

declare(strict_types=1);

namespace Core\WebSocket;

use Core\Realtime\BroadcasterInterface;
use Core\Realtime\ChannelName;

/**
 * Canaux/rooms en mémoire (un seul processus). Le serveur appelle unsubscribeAll() à la
 * fermeture de chaque connexion : aucun abonnement orphelin.
 *
 * Le hub ne décide PAS qui a le droit de s'abonner : le handler doit vérifier
 * l'autorisation (ex: via $connection->request()->attribute('user_id')) avant subscribe().
 */
final class ChannelHub implements BroadcasterInterface
{
    /** @var array<string, array<string, true>> connId => [dedupeId => true] */
    private array $seen = [];
    private const SEEN_MAX = 200;
    /** @var array<string, array<string, ConnectionInterface>> channel => [connId => connection] */
    private array $channels = [];

    /** @var array<string, array<string, true>> connId => [channel => true] */
    private array $subscriptions = [];

    public function __construct(private readonly int $maxChannelsPerConnection = 50)
    {
    }

    public function subscribe(ConnectionInterface $connection, string $channel): bool
    {
        ChannelName::assertValid($channel);

        $id = $connection->id();

        if (isset($this->subscriptions[$id][$channel])) {
            return true;
        }

        if (count($this->subscriptions[$id] ?? []) >= $this->maxChannelsPerConnection) {
            return false;
        }

        $this->channels[$channel][$id] = $connection;
        $this->subscriptions[$id][$channel] = true;

        return true;
    }

    public function unsubscribe(ConnectionInterface $connection, string $channel): void
    {
        $id = $connection->id();

        unset($this->channels[$channel][$id], $this->subscriptions[$id][$channel]);

        if (empty($this->channels[$channel])) {
            unset($this->channels[$channel]);
        }

        if (empty($this->subscriptions[$id])) {
            unset($this->subscriptions[$id]);
        }
    }

    public function unsubscribeAll(ConnectionInterface $connection): void
    {
        unset($this->seen[$connection->id()]);
        foreach (array_keys($this->subscriptions[$connection->id()] ?? []) as $channel) {
            $this->unsubscribe($connection, $channel);
        }
    }

    public function publish(string $channel, string $payload): void
    {
        $key = $this->dedupeKey($payload);   // décodé une seule fois par événement

        foreach ($this->channels[$channel] ?? [] as $id => $connection) {
            if ($key !== null && !$this->firstDelivery((string) $id, $key)) {
                continue;
            }

            $connection->send($payload);
        }
    }

    private function dedupeKey(string $payload): ?string
    {
        if (!str_contains($payload, '"dedupe_id"')) {
            return null;   // les autres messages (chat, etc.) ne sont jamais filtrés
        }

        $data = json_decode($payload, true);
        $key = is_array($data) ? ($data['dedupe_id'] ?? null) : null;

        return is_string($key) || is_int($key) ? (string) $key : null;
    }

    private function firstDelivery(string $connId, string $key): bool
    {
        if (isset($this->seen[$connId][$key])) {
            return false;
        }

        $this->seen[$connId][$key] = true;

        if (count($this->seen[$connId]) > self::SEEN_MAX) {
            unset($this->seen[$connId][array_key_first($this->seen[$connId])]);   // le plus ancien
        }

        return true;
    }

    public function publishMany(iterable $channels, string $payload): void
    {
        foreach ($channels as $channel) {
            $this->publish((string) $channel, $payload);
        }
    }

    public function publishBatch(iterable $messages): void
    {
        foreach ($messages as $message) {
            $this->publish((string) $message['channel'], (string) $message['payload']);
        }
    }

    public function subscriberCount(string $channel): int
    {
        return count($this->channels[$channel] ?? []);
    }

    /** @return list<string> */
    public function channelsOf(ConnectionInterface $connection): array
    {
        return array_keys($this->subscriptions[$connection->id()] ?? []);
    }
}
