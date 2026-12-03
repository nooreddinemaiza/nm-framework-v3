<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

use Core\Database\Connection;
use Core\Validation\RuleInterface;

final class UniqueRule implements RuleInterface
{
    /**
     * @param string|null $column Colonne à vérifier ; par défaut, le nom du champ validé.
     * @param mixed $ignoreValue Valeur de $ignoreColumn à exclure (ex: l'id de la ligne éditée).
     *
     * NOTE : $table/$column/$ignoreColumn sont interpolés directement dans le SQL sans
     * échappement d'identifiant — ils doivent venir du code (constantes de développeur),
     * jamais d'une entrée utilisateur.
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly string $table,
        private readonly ?string $column = null,
        private readonly mixed $ignoreValue = null,
        private readonly string $ignoreColumn = 'id',
    ) {
    }

    public function passes(string $field, mixed $value, array $data): bool
    {
        if ($value === null || $value === '') {
            return true;
        }

        $column   = $this->column ?? $field;
        $sql      = "SELECT COUNT(*) AS aggregate FROM {$this->table} WHERE {$column} = ?";
        $bindings = [$value];

        if ($this->ignoreValue !== null) {
            $sql       .= " AND {$this->ignoreColumn} != ?";
            $bindings[] = $this->ignoreValue;
        }

        $row = $this->connection->selectOne($sql, $bindings);

        return ((int) ($row['aggregate'] ?? 0)) === 0;
    }

    public function message(string $field): string
    {
        return "Cette valeur du champ {$field} est déjà utilisée.";
    }
}
