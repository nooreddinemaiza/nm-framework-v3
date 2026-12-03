<?php

declare(strict_types=1);

namespace Core\Http\Sse;

/**
 * Seule dépendance d'un producteur SSE : il ne sait rien de PHP-FPM, de echo ou de flush.
 */
interface SseStreamInterface
{
    /** @return bool false si le client est parti (rien n'a été écrit). */
    public function send(SseEvent $event): bool;

    /** Envoie un commentaire (ignoré côté navigateur). */
    public function comment(string $text): bool;

    /** false dès que le client est déconnecté ou que la durée maximale est atteinte. */
    public function isConnected(): bool;

    /**
     * Attend $seconds au plus, en émettant un heartbeat si le flux est resté silencieux
     * trop longtemps. Revient immédiatement si le flux n'est plus connecté.
     */
    public function wait(float $seconds): void;
}
