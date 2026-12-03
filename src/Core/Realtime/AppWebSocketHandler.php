<?php

declare(strict_types=1);

namespace Core\Realtime;

use Core\Realtime\Access\ChannelAuthorizerInterface;
use Core\Realtime\BroadcasterInterface;
use Core\Realtime\ChannelName;
use Core\WebSocket\{ChannelHub, ConnectionInterface, WebSocketHandlerInterface};
use Throwable;

/**
 * Handler générique : AUCUNE règle d'accès ici. Toutes les décisions passent par le
 * ChannelAuthorizerInterface (RuleEngine : règles en base, modifiables à chaud).
 *
 * Protocole JSON client -> serveur :
 *   {"type":"subscribe","channel":"room.7"}
 *   {"type":"unsubscribe","channel":"room.7"}
 *   {"type":"publish","channel":"room.7","data":{...}}     (si une règle "publish/allow" s'applique)
 *
 * Serveur -> client : "ready", "subscribed", "unsubscribed", "error", et pour les
 * messages publiés par un client : {"type":"message","channel","from","data"} (l'expéditeur
 * est posé PAR LE SERVEUR : il ne peut pas être usurpé).
 */
final class AppWebSocketHandler implements WebSocketHandlerInterface
{
    public function __construct(
        private readonly ChannelHub $hub,
        private readonly ChannelAuthorizerInterface $authorizer,
        private readonly BroadcasterInterface $broadcaster,
        private readonly int $maxPublishBytes = 8192,
    ) {
    }

    public function onOpen(ConnectionInterface $c): void
    {
        $userId = $this->userId($c);
        $channels = [];

        foreach ($this->authorizer->autoChannels($userId) as $channel) {
            if ($this->hub->subscribe($c, $channel)) {
                $channels[] = $channel;
            }
        }

        $this->reply($c, ['type' => 'ready', 'channels' => $channels]);
    }

    /** @return list<object|string>|null null = non fourni, autoChannels() le recalculera */
    private function authorized(ConnectionInterface $c): ?array
    {
        $authorized = $c->request()->attribute('authorized_channels');

        return is_array($authorized) ? $authorized : null;
    }

    public function onMessage(ConnectionInterface $c, string $message): void
    {
        $data = json_decode($message, true);

        if (!is_array($data) || !is_string($data['type'] ?? null)) {
            $this->error($c, 'bad_request');

            return;
        }

        $channel = $data['channel'] ?? null;

        if (!is_string($channel) || !ChannelName::isValid($channel)) {
            $this->error($c, 'bad_request');

            return;
        }

        $userId = $this->userId($c);

        switch ($data['type']) {
            case 'subscribe':
                if (!$this->authorizer->can($userId, 'subscribe', $channel)) {
                    $this->error($c, 'forbidden', $channel);

                    return;
                }

                if (!$this->hub->subscribe($c, $channel)) {
                    $this->error($c, 'too_many_channels', $channel);

                    return;
                }

                $this->reply($c, ['type' => 'subscribed', 'channel' => $channel]);

                return;

            case 'unsubscribe':
                $this->hub->unsubscribe($c, $channel);
                $this->reply($c, ['type' => 'unsubscribed', 'channel' => $channel, 'reason' => 'requested']);

                return;

            case 'publish':
                if (!$this->authorizer->can($userId, 'publish', $channel)) {
                    $this->error($c, 'forbidden', $channel);

                    return;
                }

                $payload = json_encode(
                    ['type' => 'message', 'channel' => $channel, 'from' => $userId, 'data' => $data['data'] ?? null],
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                );

                if ($payload === false || strlen($payload) > $this->maxPublishBytes) {
                    $this->error($c, 'payload_too_large', $channel);

                    return;
                }

                $this->broadcaster->publish($channel, $payload);

                return;

            default:
                $this->error($c, 'unknown_type');
        }
    }

    public function onClose(ConnectionInterface $c, int $code, string $reason): void
    {
        // Les abonnements sont déjà nettoyés par le serveur.
    }

    public function onError(ConnectionInterface $c, Throwable $error): void
    {
        // La connexion sera fermée en 1011 ; le détail est journalisé par le serveur.
    }

    private function userId(ConnectionInterface $c): string|int
    {
        $id = $c->request()->attribute('user_id');

        return (is_string($id) || is_int($id)) ? $id : '';
    }

    /** @param array<string, mixed> $payload */
    private function reply(ConnectionInterface $c, array $payload): void
    {
        $c->send((string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private function error(ConnectionInterface $c, string $code, ?string $channel = null): void
    {
        $this->reply($c, ['type' => 'error', 'code' => $code] + ($channel !== null ? ['channel' => $channel] : []));
    }
}
