<?php

declare(strict_types=1);

namespace Core\Realtime\Access;

use Core\WebSocket\ChannelHub;
use Core\WebSocket\ConnectionRegistry;

/**
 * Révoque en direct les abonnements qui ne sont plus autorisés.
 *
 * Sans cela, une règle supprimée (ou un utilisateur retiré d'une room) n'aurait d'effet
 * qu'à la prochaine connexion. À appeler depuis onTick du serveur : tick() recharge les
 * règles si besoin, revérifie tous les abonnements quand elles ont changé, puis
 * périodiquement ($interval) pour couvrir les changements de données des résolveurs
 * (appartenance à une room, rôles…).
 */
final class SubscriptionRevalidator
{
    private float $lastRun = 0.0;

    public function __construct(
        private readonly RuleEngine $engine,
        private readonly ChannelHub $hub,
        private readonly ConnectionRegistry $registry,
        private readonly float $interval = 60.0,
    ) {
    }

    public function tick(?float $now = null): void
    {
        $now ??= microtime(true);

        $changed = $this->engine->refresh($now);

        if ($changed || $now - $this->lastRun >= $this->interval) {
            $this->lastRun = $now;
            $this->run();
        }
    }

    /** @return int Nombre d'abonnements révoqués. */
    public function run(): int
    {
        $this->engine->flushProfiles();
        $revoked = 0;
        $memo = [];

        foreach ($this->registry->all() as $connection) {
            $userId = $connection->request()->attribute('user_id');

            if (!is_string($userId) && !is_int($userId)) {
                continue;
            }

            foreach ($this->hub->channelsOf($connection) as $channel) {
                $key = $userId . '|' . $channel;
                $memo[$key] ??= $this->engine->can($userId, 'subscribe', $channel);

                if ($memo[$key] === false) {
                    $this->hub->unsubscribe($connection, $channel);
                    $connection->send((string) json_encode(
                        ['type' => 'unsubscribed', 'channel' => $channel, 'reason' => 'access_revoked'],
                        JSON_UNESCAPED_UNICODE
                    ));
                    $revoked++;
                }
            }
        }

        return $revoked;
    }
}
