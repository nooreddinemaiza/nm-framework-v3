<?php

declare(strict_types=1);

namespace Core\Realtime\Access;

use Core\Database\Connection;
use InvalidArgumentException;

/** Rôles stockés dans une table (user_id, role). Noms de table/colonnes validés, issus du code. */
final class TableRoleProvider implements RoleProviderInterface
{
    public function __construct(
        private readonly Connection $connection,
        private readonly string $table = 'user_roles',
        private readonly string $userColumn = 'user_id',
        private readonly string $roleColumn = 'role',
    ) {
        foreach ([$table, $userColumn, $roleColumn] as $identifier) {
            if (preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,63}$/D', $identifier) !== 1) {
                throw new InvalidArgumentException("Identifiant SQL invalide : {$identifier}");
            }
        }
    }

    public function hasRole(string|int $userId, string $role): bool
    {
        $row = $this->connection->selectOne(
            "SELECT 1 AS ok FROM {$this->table} WHERE {$this->userColumn} = ? AND {$this->roleColumn} = ? LIMIT 1",
            [$userId, $role]
        );

        return $row !== null;
    }
}
