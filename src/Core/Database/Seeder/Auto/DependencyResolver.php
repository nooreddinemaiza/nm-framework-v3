<?php

declare(strict_types=1);

namespace Core\Database\Seeder\Auto;

use Core\Database\Seeder\Introspection\TableSchema;
use Core\Database\Seeder\SeedingException;

/**
 * Calcule l'ordre d'alimentation des tables : les tables parentes avant les
 * tables enfants.
 *
 * - Auto-référence (categories.parent_id) : ignorée ici, gérée ligne à ligne.
 * - Cycle entre tables (A -> B -> A) : on « diffère » une clé étrangère
 *   NULLABLE de la boucle (insérée à NULL puis renseignée par UPDATE une fois
 *   les deux tables remplies). Sans colonne nullable dans la boucle, le cycle
 *   est réellement insoluble : SeedingException.
 * - Références vers des tables hors sélection : considérées satisfaites
 *   (AutoSeeder s'est déjà assuré qu'elles contiennent des lignes).
 */
final class DependencyResolver
{
    /**
     * @param array<string, TableSchema> $schemas Tables sélectionnées, indexées par nom.
     * @return array{
     *     order: list<string>,
     *     deferred: array<string, array{table: string, column: string}>
     * } `deferred` est indexé par « table.colonne ».
     */
    public function resolve(array $schemas): array
    {
        /** @var array<string, list<array{column: string, ref: string, nullable: bool}>> $edges */
        $edges = [];

        foreach ($schemas as $table => $schema) {
            foreach ($schema->foreignKeys as $foreignKey) {
                $reference = $foreignKey->referencedTable;

                if ($reference === $table || !isset($schemas[$reference])) {
                    continue;
                }

                $edges[$table][] = [
                    'column' => $foreignKey->column,
                    'ref' => $reference,
                    'nullable' => $schema->column($foreignKey->column)?->nullable ?? false,
                ];
            }
        }

        $remaining = array_keys($schemas);
        $order = [];
        $deferred = [];

        while ($remaining !== []) {
            $ready = [];

            foreach ($remaining as $table) {
                $blocked = false;

                foreach ($edges[$table] ?? [] as $edge) {
                    if (isset($deferred[$table . '.' . $edge['column']])) {
                        continue;
                    }

                    if (in_array($edge['ref'], $remaining, true)) {
                        $blocked = true;
                        break;
                    }
                }

                if (!$blocked) {
                    $ready[] = $table;
                }
            }

            if ($ready === []) {
                if (!$this->deferOneEdge($remaining, $edges, $deferred)) {
                    throw SeedingException::dependencyCycle($remaining);
                }

                continue;
            }

            array_push($order, ...$ready);
            $remaining = array_values(array_diff($remaining, $ready));
        }

        return ['order' => $order, 'deferred' => $deferred];
    }

    /**
     * Diffère la première clé étrangère nullable encore bloquante.
     *
     * @param list<string> $remaining
     * @param array<string, list<array{column: string, ref: string, nullable: bool}>> $edges
     * @param array<string, array{table: string, column: string}> $deferred
     */
    private function deferOneEdge(array $remaining, array $edges, array &$deferred): bool
    {
        foreach ($remaining as $table) {
            foreach ($edges[$table] ?? [] as $edge) {
                $key = $table . '.' . $edge['column'];

                if (isset($deferred[$key]) || !$edge['nullable'] || !in_array($edge['ref'], $remaining, true)) {
                    continue;
                }

                $deferred[$key] = ['table' => $table, 'column' => $edge['column']];

                return true;
            }
        }

        return false;
    }
}
