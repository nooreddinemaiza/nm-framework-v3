<?php

declare(strict_types=1);

namespace Core\WebSocket;

interface WebSocketServerInterface
{
    /** Boucle bloquante ; retourne après stop() ou SIGTERM/SIGINT, connexions fermées proprement. */
    public function run(): void;

    /** Demande un arrêt propre (utilisable depuis un gestionnaire de signal). */
    public function stop(): void;
}
