<?php

declare(strict_types=1);

namespace Core\Http\Sse;

use Closure;
use Core\Http\Request;
use Core\Http\SessionInterface;
use Core\Http\StreamedResponse;
use Throwable;

/**
 * Réponse Server-Sent Events.
 *
 * IMPORTANT : authentifier et autoriser AVANT de retourner cette réponse. Une fois le
 * flux ouvert, le statut ne peut plus changer.
 *
 * Le producteur reçoit le flux et l'en-tête Last-Event-ID (donnée CLIENT, donc non fiable :
 * nettoyée et bornée à 255 caractères, mais à traiter comme une entrée utilisateur).
 */
class SseResponse extends StreamedResponse
{
    /**
     * @param callable(SseStreamInterface, ?string): void $producer
     * @param (callable(Throwable): void)|null $onError Journalisation ; rien n'est exposé au client.
     * @param (Closure(): SseStreamInterface)|null $streamFactory Remplaçable pour les tests.
     */
    public function __construct(
        callable $producer,
        ?Request $request = null,
        ?SessionInterface $session = null,
        float $heartbeatInterval = 15.0,
        float $maxDuration = 300.0,
        ?int $retryMs = 3000,
        private readonly mixed $onError = null,
        ?Closure $streamFactory = null,
        int $status = 200,
        array $headers = [],
    ) {
        $lastEventId = self::readLastEventId($request);

        parent::__construct(
            function () use ($producer, $lastEventId, $session, $heartbeatInterval, $maxDuration, $retryMs, $streamFactory): void {
                $this->prepareProcess($session, $maxDuration);

                $stream = $streamFactory !== null
                    ? $streamFactory()
                    : new SapiSseStream($heartbeatInterval, $maxDuration);

                try {
                    if ($retryMs !== null) {
                        $stream->send(new SseEvent(data: '', retry: $retryMs));
                    }

                    $producer($stream, $lastEventId);
                } catch (Throwable $e) {
                    if ($this->onError !== null) {
                        try {
                            ($this->onError)($e);
                        } catch (Throwable) {
                            // La journalisation ne doit jamais casser la fermeture du flux.
                        }
                    }
                }
            },
            $status,
            $headers,
        );

        $this->withHeader('Content-Type', 'text/event-stream; charset=UTF-8');
        $this->withHeader('Cache-Control', 'no-cache, no-transform');
        $this->withHeader('X-Accel-Buffering', 'no');
        $this->withHeader('X-Content-Type-Options', 'nosniff');
        // Pas de "Connection: keep-alive" : interdit en HTTP/2, géré par le serveur frontal.
    }

    private static function readLastEventId(?Request $request): ?string
    {
        $raw = $request?->header('Last-Event-ID');

        if ($raw === null) {
            return null;
        }

        $clean = preg_replace('/[\x00-\x1F\x7F]/', '', $raw) ?? '';
        $clean = substr($clean, 0, 255);

        return $clean === '' ? null : $clean;
    }

    /**
     * Libère le verrou de session, supprime les tampons de sortie et borne le processus.
     */
    private function prepareProcess(?SessionInterface $session, float $maxDuration): void
    {
        if ($session !== null && $session->isStarted()) {
            $session->save();
        } elseif (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        ignore_user_abort(true);
        // Filet de sécurité (temps CPU sous Linux) ; la vraie borne est maxDuration.
        @set_time_limit((int) ceil($maxDuration) + 30);
        @ini_set('zlib.output_compression', '0');
        @ini_set('implicit_flush', '1');

        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
    }
}
