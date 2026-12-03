<?php

declare(strict_types=1);

namespace Core\Realtime;

/**
 * Diffusion de messages sur des canaux. Implémentations : ChannelHub (mémoire, un seul
 * processus), LogBroadcaster (journal partagé entre processus), plus tard Redis.
 *
 * Pour notifier N destinataires, utilisez publishMany() / publishBatch() : un seul appel
 * (quelques requêtes SQL au total) au lieu de N publish().
 */
interface BroadcasterInterface
{
    public function publish(string $channel, string $payload): void;

    /**
     * Même message vers plusieurs canaux (doublons ignorés). Tout est validé AVANT
     * toute écriture : un nom de canal invalide ne laisse aucun message partiel.
     *
     * @param iterable<string> $channels
     */
    public function publishMany(iterable $channels, string $payload): void;

    /**
     * Messages différents (personnalisés) vers des canaux différents, en une fois.
     *
     * @param iterable<array{channel: string, payload: string}> $messages
     */
    public function publishBatch(iterable $messages): void;
}
