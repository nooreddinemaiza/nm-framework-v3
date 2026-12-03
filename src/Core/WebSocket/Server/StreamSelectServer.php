<?php

declare(strict_types=1);

namespace Core\WebSocket\Server;

use Closure;
use Core\Http\ClientIpResolver;
use Core\Http\Request;
use Core\Http\Response;
use Core\Logging\LoggerInterface;
use Core\WebSocket\ChannelHub;
use Core\WebSocket\ConnectionRegistry;
use Core\WebSocket\Protocol\Frame;
use Core\WebSocket\Protocol\Handshake;
use Core\WebSocket\Protocol\HandshakeException;
use Core\WebSocket\Protocol\ProtocolException;
use Core\WebSocket\WebSocketConfig;
use Core\WebSocket\WebSocketHandlerInterface;
use Core\WebSocket\WebSocketServerInterface;
use RuntimeException;
use Throwable;

/**
 * Serveur WebSocket mono-processus basé sur stream_select().
 *
 * Choix assumé : aucune extension requise, code entièrement auditable. Limites : un seul
 * cœur, 1024 descripteurs maximum (voir WebSocketConfig::HARD_MAX_CONNECTIONS), un
 * handler lent bloque tous les clients. À placer DERRIÈRE nginx (TLS, wss://) et à lier
 * sur 127.0.0.1. Au-delà, remplacer par un autre WebSocketServerInterface.
 *
 * Aucun détail interne n'est jamais envoyé au client : les erreurs de handler donnent
 * un 1011 générique, le détail ne va que dans le logger.
 */
final class StreamSelectServer implements WebSocketServerInterface
{
    private const TICK_SECONDS = 0.25;

    /** @var resource|null */
    private $server = null;

    private bool $stopping = false;

    /** @var array<int, StreamConnection> */
    private array $connections = [];

    private readonly ClientIpResolver $ipResolver;
    private readonly ConnectionRegistry $registry;
    private readonly ?Closure $guard;
    private readonly ?Closure $onTick;

    /**
     * @param (callable(Request): ?Response)|null $guard Retourne une Response pour REFUSER, null pour accepter.
     * @param (callable(): void)|null $onTick Appelé environ toutes les 250 ms.
     */
    public function __construct(
        private readonly string $address,
        private readonly WebSocketHandlerInterface $handler,
        private readonly WebSocketConfig $config = new WebSocketConfig(),
        ?callable $guard = null,
        private readonly ?ChannelHub $hub = null,
        private readonly ?LoggerInterface $logger = null,
        ?callable $onTick = null,
        ?ConnectionRegistry $registry = null,
    ) {
        $this->guard      = $guard !== null ? Closure::fromCallable($guard) : null;
        $this->onTick     = $onTick !== null ? Closure::fromCallable($onTick) : null;
        $this->registry   = $registry ?? new ConnectionRegistry();
        $this->ipResolver = new ClientIpResolver($config->trustedProxies);
    }

    public function registry(): ConnectionRegistry
    {
        return $this->registry;
    }

    public function stop(): void
    {
        $this->stopping = true;
    }

    public function run(): void
    {
        $this->listen();
        $restoreSignals = $this->installSignals();
        $nextTick       = microtime(true) + self::TICK_SECONDS;

        try {
            while (!$this->stopping) {
                $read  = [$this->server];
                $write = [];

                foreach ($this->connections as $conn) {
                    $read[] = $conn->socket();

                    if ($conn->hasPendingWrite()) {
                        $write[] = $conn->socket();
                    }
                }

                $except = null;
                $ready  = @stream_select($read, $write, $except, 0, (int) (self::TICK_SECONDS * 1_000_000));

                if ($ready === false) {
                    usleep(5_000); // interrompu par un signal : on réévalue $stopping

                    continue;
                }

                foreach ($read as $socket) {
                    if ($socket === $this->server) {
                        $this->acceptClients();
                    } elseif (isset($this->connections[(int) $socket])) {
                        $this->readFrom($this->connections[(int) $socket]);
                    }
                }

                foreach ($write as $socket) {
                    $conn = $this->connections[(int) $socket] ?? null;

                    if ($conn !== null && !$conn->flush()) {
                        $this->destroy($conn);
                    }
                }

                $now = microtime(true);
                $this->reap($now);

                if ($now >= $nextTick) {
                    $this->maintain($now);
                    $this->tick();
                    $nextTick = $now + self::TICK_SECONDS;
                }
            }
        } finally {
            $this->shutdown();
            $restoreSignals();
        }
    }

    // ------------------------------------------------------------------ setup

    private function listen(): void
    {
        $server = @stream_socket_server($this->address, $errno, $errstr);

        if ($server === false) {
            throw new RuntimeException("Impossible d'écouter sur {$this->address} : {$errstr} ({$errno})");
        }

        stream_set_blocking($server, false);
        $this->server = $server;
    }

    /** @return Closure(): void Restaure les signaux. */
    private function installSignals(): Closure
    {
        if (!function_exists('pcntl_async_signals') || !function_exists('pcntl_signal')) {
            return static function (): void {
            };
        }

        $previous = pcntl_async_signals(true);
        $handler  = function (): void {
            $this->stop();
        };

        pcntl_signal(SIGTERM, $handler);
        pcntl_signal(SIGINT, $handler);

        return static function () use ($previous): void {
            pcntl_signal(SIGTERM, SIG_DFL);
            pcntl_signal(SIGINT, SIG_DFL);
            pcntl_async_signals($previous);
        };
    }

    // ----------------------------------------------------------------- accept

    private function acceptClients(): void
    {
        for ($i = 0; $i < 64; $i++) {
            $client = @stream_socket_accept($this->server, 0, $peer);

            if ($client === false) {
                return;
            }

            stream_set_blocking($client, false);

            if (count($this->connections) >= $this->config->maxConnections) {
                @fwrite($client, "HTTP/1.1 503 Service Unavailable\r\nConnection: close\r\nContent-Length: 0\r\n\r\n");
                @fclose($client);

                continue;
            }

            $conn = new StreamConnection(
                $client,
                bin2hex(random_bytes(8)),
                self::parsePeerIp((string) $peer),
                $this->config,
                (int) $client,
            );

            $this->connections[$conn->key] = $conn;
        }
    }

    private static function parsePeerIp(string $peer): string
    {
        if (preg_match('/^\[?([0-9a-fA-F:.]+)\]?:\d+$/D', $peer, $m) === 1) {
            return $m[1];
        }

        return 'unknown';
    }

    // ------------------------------------------------------------------- read

    private function readFrom(StreamConnection $conn): void
    {
        $data = @fread($conn->socket(), 16384);

        if ($data === false || ($data === '' && feof($conn->socket()))) {
            $this->destroy($conn);

            return;
        }

        if ($data === '' || $conn->closeAfterFlush) {
            return; // rien à lire, ou fermeture en cours : on ignore les octets entrants
        }

        $conn->lastSeen = microtime(true);

        if ($conn->state === StreamConnection::HANDSHAKE) {
            $this->handshake($conn, $data);
        } elseif ($conn->state === StreamConnection::OPEN || $conn->state === StreamConnection::CLOSING) {
            $this->frames($conn, $data);
        }
    }

    private function handshake(StreamConnection $conn, string $data): void
    {
        $conn->handshakeBuffer .= $data;
        $limit = $this->config->maxHeaderBytes;
        $end   = strpos($conn->handshakeBuffer, "\r\n\r\n");

        if (($end === false && strlen($conn->handshakeBuffer) > $limit) || ($end !== false && $end > $limit)) {
            $this->refuse($conn, new HandshakeException(431, 'Request Header Fields Too Large'));

            return;
        }

        if ($end === false) {
            return;
        }

        $rest = (string) substr($conn->handshakeBuffer, $end + 4);

        try {
            $parsed  = Handshake::parse(substr($conn->handshakeBuffer, 0, $end));
            $ip      = $this->ipResolver->resolve($conn->peerIp, $parsed['headers']['x-forwarded-for'] ?? null);
            $request = Handshake::buildRequest($parsed, $ip);
            $key     = Handshake::validate($request, $this->config);

            if ($this->registry->countForIp($ip) >= $this->config->maxConnectionsPerIp) {
                throw new HandshakeException(503, 'Service Unavailable', ['Retry-After' => '5']);
            }
        } catch (HandshakeException $e) {
            $this->refuse($conn, $e);

            return;
        }

        if ($this->guard !== null) {
            try {
                $denied = ($this->guard)($request);
            } catch (Throwable $e) {
                $this->logError('Erreur du guard WebSocket : ' . $e->getMessage(), $conn, $e);
                $this->refuse($conn, new HandshakeException(500, 'Internal Server Error'));

                return;
            }

            if ($denied instanceof Response) {
                $this->refuseRaw($conn, Handshake::toWire($denied));

                return;
            }
        }

        $conn->upgrade($request, $ip);
        $conn->queue(Handshake::switchingProtocols($key));
        $conn->opened = true;
        $this->registry->add($conn);

        try {
            $this->handler->onOpen($conn);
        } catch (Throwable $e) {
            $this->handlerFailed($conn, $e);
        }

        if ($rest !== '' && $conn->state === StreamConnection::OPEN) {
            $this->frames($conn, $rest);
        }
    }

    private function frames(StreamConnection $conn, string $data): void
    {
        try {
            $frames = $conn->decoder->feed($data);
        } catch (ProtocolException $e) {
            $this->fail($conn, $e->closeCode, $e->getMessage());

            return;
        }

        foreach ($frames as $frame) {
            if ($conn->closeAfterFlush || $conn->state === StreamConnection::CLOSED) {
                return;
            }

            $this->frame($conn, $frame);
        }
    }

    private function frame(StreamConnection $conn, Frame $frame): void
    {
        if ($frame->opcode === Frame::PONG) {
            $conn->awaitingPong = false;

            return;
        }

        if ($frame->opcode === Frame::CLOSE) {
            $this->peerClose($conn, $frame);

            return;
        }

        if ($conn->state !== StreamConnection::OPEN) {
            return; // fermeture en cours : on ignore le reste
        }

        if (!$conn->consumeToken(microtime(true))) {
            $this->fail($conn, 4429, 'Rate limit exceeded');

            return;
        }

        switch ($frame->opcode) {
            case Frame::PING:
                $conn->queue(Frame::encode(Frame::PONG, $frame->payload));

                return;

            case Frame::BINARY:
                // Le handler ne reçoit que du texte UTF-8 : le binaire est refusé.
                $this->fail($conn, 1003, 'Binary data not supported');

                return;

            case Frame::TEXT:
                try {
                    $this->handler->onMessage($conn, $frame->payload);
                } catch (Throwable $e) {
                    $this->handlerFailed($conn, $e);
                }

                return;
        }
    }

    private function peerClose(StreamConnection $conn, Frame $frame): void
    {
        $code = 1005;

        if (strlen($frame->payload) >= 2) {
            $code = unpack('n', substr($frame->payload, 0, 2))[1];
            $conn->peerCloseReason = substr($frame->payload, 2);
        }

        $conn->peerCloseCode = $code;

        if ($conn->state === StreamConnection::OPEN) {
            $conn->close($code === 1005 ? 1000 : $code);
        }

        $this->flushThenClose($conn);
    }

    // ------------------------------------------------------------ close logic

    private function fail(StreamConnection $conn, int $code, string $reason): void
    {
        $conn->close($code, $reason);
        $this->flushThenClose($conn);
    }

    private function flushThenClose(StreamConnection $conn): void
    {
        $conn->closeAfterFlush = true;
        $conn->hardDeadline    = microtime(true) + $this->config->closeTimeout;
    }

    private function refuse(StreamConnection $conn, HandshakeException $e): void
    {
        $this->refuseRaw($conn, Handshake::rejection($e));
    }

    private function refuseRaw(StreamConnection $conn, string $wire): void
    {
        $conn->queue($wire);
        $conn->state = StreamConnection::CLOSING;
        $this->flushThenClose($conn);
    }

    private function handlerFailed(StreamConnection $conn, Throwable $e): void
    {
        $this->logError('Erreur du handler WebSocket : ' . $e->getMessage(), $conn, $e);

        try {
            $this->handler->onError($conn, $e);
        } catch (Throwable $inner) {
            $this->logError('Erreur dans onError : ' . $inner->getMessage(), $conn, $inner);
        }

        $this->fail($conn, 1011, 'Internal error'); // jamais de détail côté client
    }

    private function destroy(StreamConnection $conn): void
    {
        if ($conn->state === StreamConnection::CLOSED) {
            return;
        }

        $conn->closeSocket();
        unset($this->connections[$conn->key]);

        if (!$conn->opened) {
            return;
        }

        $this->hub?->unsubscribeAll($conn);
        $this->registry->remove($conn->id());

        $code   = $conn->peerCloseCode ?? $conn->ownCloseCode ?? 1006;
        $reason = $conn->peerCloseCode !== null ? $conn->peerCloseReason : $conn->ownCloseReason;

        try {
            $this->handler->onClose($conn, $code, $reason);
        } catch (Throwable $e) {
            $this->logError('Erreur dans onClose : ' . $e->getMessage(), $conn, $e);
        }
    }

    // ------------------------------------------------------------ maintenance

    private function reap(float $now): void
    {
        foreach ($this->connections as $conn) {
            if ($conn->overflowed
                || ($conn->closeAfterFlush && !$conn->hasPendingWrite())
                || ($conn->hardDeadline !== null && $now > $conn->hardDeadline)
            ) {
                $this->destroy($conn);
            }
        }
    }

    private function maintain(float $now): void
    {
        foreach ($this->connections as $conn) {
            if ($conn->closeAfterFlush) {
                continue;
            }

            switch ($conn->state) {
                case StreamConnection::HANDSHAKE:
                    if ($now - $conn->connectedAt > $this->config->handshakeTimeout) {
                        $this->refuse($conn, new HandshakeException(408, 'Request Timeout'));
                    }
                    break;

                case StreamConnection::OPEN:
                    if ($conn->awaitingPong) {
                        if ($now - $conn->pingSentAt > $this->config->pongTimeout) {
                            $this->fail($conn, 1001, 'Ping timeout');
                        }
                    } elseif ($now - $conn->lastSeen >= $this->config->pingInterval) {
                        $conn->queue(Frame::encode(Frame::PING, ''));
                        $conn->awaitingPong = true;
                        $conn->pingSentAt   = $now;
                    }
                    break;

                case StreamConnection::CLOSING:
                    if ($now - $conn->closeSentAt > $this->config->closeTimeout) {
                        $this->destroy($conn);
                    }
                    break;
            }
        }
    }

    private function tick(): void
    {
        if ($this->onTick === null) {
            return;
        }

        try {
            ($this->onTick)();
        } catch (Throwable $e) {
            $this->logError('Erreur dans onTick : ' . $e->getMessage(), null, $e);
        }
    }

    private function shutdown(): void
    {
        foreach ($this->connections as $conn) {
            $conn->close(1001, 'Server shutting down');
        }

        $deadline = microtime(true) + 2.0;

        do {
            $pending = false;

            foreach ($this->connections as $conn) {
                if ($conn->hasPendingWrite()) {
                    $conn->flush();
                    $pending = $pending || $conn->hasPendingWrite();
                }
            }

            if ($pending) {
                usleep(10_000);
            }
        } while ($pending && microtime(true) < $deadline);

        foreach ($this->connections as $conn) {
            $this->destroy($conn);
        }

        if (is_resource($this->server)) {
            @fclose($this->server);
        }

        $this->server = null;
    }

    private function logError(string $message, ?StreamConnection $conn, Throwable $e): void
    {
        $this->logger?->error($message, [
            'connection' => $conn?->id(),
            'exception'  => $e::class,
        ]);
    }
}
