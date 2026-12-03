<?php

declare(strict_types=1);

namespace Core\Realtime\Access;

/**
 * Résolveur nommé, enregistré dans le code (jamais dans la table : aucune requête ni
 * expression n'est exécutée à partir de données de la table).
 */
interface AccessResolverInterface
{
    /**
     * @param string $resourceId Valeur du paramètre du canal (ex: l'id de la room), ou le canal entier.
     */
    public function check(string|int $userId, string $resourceId, string $channel): bool;
}
