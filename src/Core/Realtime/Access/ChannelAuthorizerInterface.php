<?php

declare(strict_types=1);

namespace Core\Realtime\Access;

interface ChannelAuthorizerInterface
{
    /** @param 'subscribe'|'publish' $action */
    public function can(string|int $userId, string $action, string $channel): bool;

    /**
     * Canaux auxquels un utilisateur est abonné d'office à la connexion : règles
     * auto_subscribe (d'organisations actives), développées avec ses groupes/rôles,
     * puis filtrées par can() (les deny et les résolveurs décident).
     *
     * @return list<string>
     */
    public function autoChannels(string|int $userId): array;
}