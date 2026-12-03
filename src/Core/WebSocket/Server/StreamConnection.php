<?php

declare(strict_types=1);

namespace Core\WebSocket\Server;

use Core\Http\Request;
use Core\WebSocket\ConnectionInterface;
use Core\WebSocket\Protocol\Frame;
use Core\WebSocket\Protocol\FrameDecoder;
use Core\WebSocket\WebSocketConfig;
use LogicException;

/**
 * État d'une connexion : tampon d'écriture borné, décodeur, débit, cycle de fermeture.
 * Les propriétés publiques sont destinées à StreamSelectServer uniquement ; les
 * handlers n'utilisent que ConnectionInterface.
 */
final class StreamConnection implements ConnectionInterface
{
    public const HANDSHAKE = 0;
    public const OPEN      = 1;
    public const CLOSING   = 2;
    public const CLOSED    = 3;

    public int $state = self::HANDSHAKE;
    public string $handshakeBuffer = '';
    public ?FrameDecoder $decoder = null;

    public bool $opened = false;
    public bool $closeAfterFlush = false;
    public bool $overflowed = false;
    public ?float $hardDeadline = null;

    public bool $awaitingPong = false;
    public float $pingSentAt = 0.0;
    public float $lastSeen;
    public float $closeSentAt = 0.0;
    public readonly float $connectedAt;

    public ?int $peerCloseCode = null;
    public string $peerCloseReason = '';
    public ?int $ownCloseCode = null;
    public string $ownCloseReason = '';

    private string $writeBuffer = '';
    private float $tokens;
    private float $bucketAt;
    private ?Request $request = null;
    private string $ip;

    /** @param resource $socket */
    public function __construct(
        private $socket,
        private readonly string $id,
        public readonly string $peerIp,
        private readonly WebSocketConfig $config,
        public readonly int $key,
    ) {
        $this->ip          = $peerIp;
        $this->connectedAt = $this->lastSeen = $this->bucketAt = microtime(true);
        $this->tokens      = (float) $config->rateBurst;
    }

    /** @return resource */
    public function socket()
    {
        return $this->socket;
    }

    public function id(): string
    {
        return $this->id;
    }

    public function ip(): string
    {
        return $this->ip;
    }

    public function request(): Request
    {
        return $this->request ?? throw new LogicException('Handshake non terminé.');
    }

    public function upgrade(Request $request, string $clientIp): void
    {
        $this->request = $request;
        $this->ip      = $clientIp;
        $this->state   = self::OPEN;
        $this->decoder = new FrameDecoder($this->config->maxMessageSize);
        $this->handshakeBuffer = '';
    }

    public function isOpen(): bool
    {
        return $this->state === self::OPEN;
    }

    public function send(string $text): bool
    {
        return $this->state === self::OPEN && $this->queue(Frame::encode(Frame::TEXT, $text));
    }

    public function sendBinary(string $data): bool
    {
        return $this->state === self::OPEN && $this->queue(Frame::encode(Frame::BINARY, $data));
    }

    public function close(int $code = 1000, string $reason = ''): void
    {
        if ($this->state !== self::OPEN) {
            return;
        }

        $this->queue(Frame::close($code, $reason));
        $this->state          = self::CLOSING;
        $this->ownCloseCode   = $code;
        $this->ownCloseReason = $reason;
        $this->closeSentAt    = microtime(true);
    }

    /** Écrit dans le tampon ; false (et connexion marquée à couper) si la limite est dépassée. */
    public function queue(string $bytes): bool
    {
        if ($this->overflowed) {
            return false;
        }

        if (strlen($this->writeBuffer) + strlen($bytes) > $this->config->writeBufferLimit) {
            $this->overflowed = true;

            return false;
        }

        $this->writeBuffer .= $bytes;

        return true;
    }

    public function hasPendingWrite(): bool
    {
        return $this->writeBuffer !== '';
    }

    /** @return bool false si la socket est inutilisable */
    public function flush(): bool
    {
        if ($this->writeBuffer === '') {
            return true;
        }

        $written = @fwrite($this->socket, $this->writeBuffer);

        if ($written === false) {
            return false;
        }

        $this->writeBuffer = (string) substr($this->writeBuffer, $written);

        return true;
    }

    /** Seau à jetons : rafale autorisée puis débit régulier. */
    public function consumeToken(float $now): bool
    {
        $this->tokens = min(
            (float) $this->config->rateBurst,
            $this->tokens + ($now - $this->bucketAt) * $this->config->rateRefillPerSecond,
        );
        $this->bucketAt = $now;

        if ($this->tokens < 1.0) {
            return false;
        }

        $this->tokens -= 1.0;

        return true;
    }

    public function closeSocket(): void
    {
        $this->state = self::CLOSED;
        $this->writeBuffer = '';

        if (is_resource($this->socket)) {
            @fclose($this->socket);
        }
    }
}
