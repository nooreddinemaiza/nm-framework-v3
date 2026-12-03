<?php

declare(strict_types=1);

namespace Core\Realtime\Access;

use Core\Database\Connection;
use InvalidArgumentException;

/**
 * Résolveur générique "l'utilisateur appartient à la ressource" via une table de liaison.
 * Les noms de table/colonnes viennent du CODE (jamais de la table de règles) et sont validés.
 *
 *   $engine->registerResolver('room_member',
 *       new TableMembershipResolver($connection, 'room_members', 'user_id', 'room_id'));
 */
final class TableMembershipResolver implements AccessResolverInterface
{
    public function __construct(
        private readonly Connection $connection,
        private readonly string $table,
        private readonly string $userColumn,
        private readonly string $resourceColumn,
    ) {
        foreach ([$table, $userColumn, $resourceColumn] as $identifier) {
            if (preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,63}$/D', $identifier) !== 1) {
                throw new InvalidArgumentException("Identifiant SQL invalide : {$identifier}");
            }
        }
    }

    public function check(string|int $userId, string $resourceId, string $channel): bool
    {
        $row = $this->connection->selectOne(
            "SELECT 1 AS ok FROM {$this->table} WHERE {$this->userColumn} = ? AND {$this->resourceColumn} = ? LIMIT 1",
            [$userId, $resourceId]
        );

        return $row !== null;
    }
}
