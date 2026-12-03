<?php

declare(strict_types=1);

namespace Core\Database\Seeder\Auto;

use Core\Database\Connection;
use Core\Database\Grammar\GrammarInterface;

/**
 * Valeurs disponibles dans une colonne référencée (clé primaire ou toute
 * autre colonne ciblée par une clé étrangère), chargées à la demande depuis
 * la base. Plafonné à LIMIT valeurs distinctes par colonne.
 */
final class ReferencePool
{
    private const LIMIT = 10000;

    /** @var array<string, list<mixed>> */
    private array $values = [];

    public function __construct(
        private readonly Connection $connection,
        private readonly GrammarInterface $grammar,
    ) {
    }

    /**
     * @return list<mixed>
     */
    public function values(string $table, string $column): array
    {
        return $this->values[$this->key($table, $column)] ??= $this->load($table, $column);
    }

    /**
     * Ajoute une valeur fraîchement insérée (tables auto-référencées). Sans
     * effet si la colonne n'a pas encore été chargée : le prochain chargement
     * la lira directement en base.
     */
    public function add(string $table, string $column, mixed $value): void
    {
        $key = $this->key($table, $column);

        if (isset($this->values[$key])) {
            $this->values[$key][] = $value;
        }
    }

    /** À appeler quand une table vient d'être alimentée : ses valeurs sont périmées. */
    public function forget(string $table): void
    {
        $prefix = $table . "\0";

        foreach (array_keys($this->values) as $key) {
            if (str_starts_with($key, $prefix)) {
                unset($this->values[$key]);
            }
        }
    }

    private function key(string $table, string $column): string
    {
        return $table . "\0" . $column;
    }

    /**
     * @return list<mixed>
     */
    private function load(string $table, string $column): array
    {
        $wrappedColumn = $this->grammar->wrapIdentifier($column);

        $rows = $this->connection->select(
            'SELECT DISTINCT ' . $wrappedColumn . ' AS ref_value FROM '
            . $this->grammar->wrapIdentifier($table)
            . ' WHERE ' . $wrappedColumn . ' IS NOT NULL LIMIT ' . self::LIMIT
        );

        return array_column($rows, 'ref_value');
    }
}
