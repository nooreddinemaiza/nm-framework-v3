<?php

declare(strict_types=1);

namespace Core\Http\Sse;

use Closure;

/**
 * Flux SSE pour un SAPI classique (PHP-FPM, Apache) : echo + flush.
 *
 * La déconnexion n'est détectée par PHP qu'à l'écriture ; le heartbeat garantit donc
 * qu'un client parti est repéré en au plus $heartbeatInterval secondes.
 */
final class SapiSseStream implements SseStreamInterface
{
    private readonly float $startedAt;
    private float $lastWrite;
    private bool $closed = false;

    /** @var Closure(string): void */
    private readonly Closure $writer;

    /**
     * @param (Closure(string): void)|null $writer Remplaçable pour les tests.
     */
    public function __construct(
        private readonly float $heartbeatInterval = 15.0,
        private readonly float $maxDuration = 300.0,
        ?Closure $writer = null,
    ) {
        $this->startedAt = microtime(true);
        $this->lastWrite = $this->startedAt;
        $this->writer    = $writer ?? static function (string $chunk): void {
            echo $chunk;

            if (ob_get_level() > 0) {
                @ob_flush();
            }

            flush();
        };
    }

    public function send(SseEvent $event): bool
    {
        return $this->write($event->format());
    }

    public function comment(string $text): bool
    {
        return $this->write(SseEvent::formatComment($text));
    }

    public function isConnected(): bool
    {
        if (!$this->closed
            && (connection_aborted() === 1 || microtime(true) - $this->startedAt >= $this->maxDuration)
        ) {
            $this->closed = true;
        }

        return !$this->closed;
    }

    public function wait(float $seconds): void
    {
        $deadline = microtime(true) + max(0.0, $seconds);

        while ($this->isConnected()) {
            $now = microtime(true);

            if ($now - $this->lastWrite >= $this->heartbeatInterval) {
                $this->comment('hb');
            }

            $remaining = $deadline - microtime(true);

            if ($remaining <= 0.0) {
                return;
            }

            usleep((int) (min($remaining, 0.1) * 1_000_000));
        }
    }

    private function write(string $chunk): bool
    {
        if (!$this->isConnected()) {
            return false;
        }

        ($this->writer)($chunk);
        $this->lastWrite = microtime(true);

        if (connection_aborted() === 1) {
            $this->closed = true;

            return false;
        }

        return true;
    }
}
