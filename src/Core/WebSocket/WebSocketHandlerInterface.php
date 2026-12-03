<?php

declare(strict_types=1);

namespace Core\WebSocket;

use Throwable;

interface WebSocketHandlerInterface
{
    public function onOpen(ConnectionInterface $connection): void;

    /** Message texte UTF-8 valide, taille déjà bornée par WebSocketConfig. */
    public function onMessage(ConnectionInterface $connection, string $message): void;

    /** Appelé exactement une fois par connexion ouverte. $code vaut 1006 si la fermeture est anormale. */
    public function onClose(ConnectionInterface $connection, int $code, string $reason): void;

    /** Appelé quand onOpen/onMessage lève une exception ; la connexion sera fermée en 1011. */
    public function onError(ConnectionInterface $connection, Throwable $error): void;
}
