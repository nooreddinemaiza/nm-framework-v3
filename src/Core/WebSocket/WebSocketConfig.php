<?php

declare(strict_types=1);

namespace Core\WebSocket;

use InvalidArgumentException;

/**
 * Valeurs par défaut sûres : aucune origine autorisée, texte seul (le binaire est refusé en 1003), tampons bornés.
 */
final class WebSocketConfig
{
    /** select() est limité à 1024 descripteurs : on garde de la marge. */
    public const HARD_MAX_CONNECTIONS = 1000;

    /**
     * @param list<string> $allowedOrigins     Origines exactes (ex: "https://app.example.com"). Jamais "*".
     * @param list<string> $trustedProxies     IP/CIDR des proxys dont on accepte X-Forwarded-For.
     */
    public function __construct(
        public readonly array $allowedOrigins = [],
        public readonly bool $allowMissingOrigin = false,
        public readonly array $trustedProxies = [],
        public readonly int $maxHeaderBytes = 8192,
        public readonly float $handshakeTimeout = 5.0,
        public readonly int $maxMessageSize = 65536,
        public readonly int $maxConnections = 500,
        public readonly int $maxConnectionsPerIp = 6,
        public readonly int $writeBufferLimit = 1_048_576,
        public readonly float $pingInterval = 30.0,
        public readonly float $pongTimeout = 10.0,
        public readonly float $closeTimeout = 5.0,
        public readonly int $rateBurst = 20,
        public readonly float $rateRefillPerSecond = 10.0,
    ) {
        if ($maxConnections < 1 || $maxConnections > self::HARD_MAX_CONNECTIONS) {
            throw new InvalidArgumentException(
                'maxConnections doit être compris entre 1 et ' . self::HARD_MAX_CONNECTIONS . ' (limite de select()).'
            );
        }

        if ($maxMessageSize < 1 || $maxHeaderBytes < 512 || $writeBufferLimit < 1024 || $rateBurst < 1) {
            throw new InvalidArgumentException('Configuration WebSocket invalide.');
        }

        foreach ($allowedOrigins as $origin) {
            if ($origin === '*' || !is_string($origin)) {
                throw new InvalidArgumentException('Origine WebSocket invalide : le joker "*" est interdit.');
            }
        }
    }
}
