<?php

declare(strict_types=1);

namespace Core\WebSocket;

/**
 * Connexions ouvertes (handshake terminé), indexées par id et comptées par IP.
 */
final class ConnectionRegistry
{
    /** @var array<string, ConnectionInterface> */
    private array $connections = [];

    /** @var array<string, int> */
    private array $perIp = [];

    public function add(ConnectionInterface $connection): void
    {
        if (isset($this->connections[$connection->id()])) {
            return;
        }

        $this->connections[$connection->id()] = $connection;
        $this->perIp[$connection->ip()]       = ($this->perIp[$connection->ip()] ?? 0) + 1;
    }

    public function remove(string $id): void
    {
        $connection = $this->connections[$id] ?? null;

        if ($connection === null) {
            return;
        }

        unset($this->connections[$id]);

        $ip = $connection->ip();

        if (($this->perIp[$ip] ?? 0) <= 1) {
            unset($this->perIp[$ip]);
        } else {
            $this->perIp[$ip]--;
        }
    }

    public function get(string $id): ?ConnectionInterface
    {
        return $this->connections[$id] ?? null;
    }

    /** @return array<string, ConnectionInterface> */
    public function all(): array
    {
        return $this->connections;
    }

    public function count(): int
    {
        return count($this->connections);
    }

    public function countForIp(string $ip): int
    {
        return $this->perIp[$ip] ?? 0;
    }
}
