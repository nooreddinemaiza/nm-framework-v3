<?php

declare(strict_types=1);

namespace Core\WebSocket;

use Core\Http\Request;

interface ConnectionInterface
{
    public function id(): string;

    /** IP réelle du client (après résolution des proxys de confiance). */
    public function ip(): string;

    /** Requête du handshake ; contient les attributs posés par le guard (ex: user_id). */
    public function request(): Request;

    public function isOpen(): bool;

    /** @return bool false si la connexion n'est plus ouverte ou si son tampon est saturé. */
    public function send(string $text): bool;

    public function sendBinary(string $data): bool;

    public function close(int $code = 1000, string $reason = ''): void;
}
