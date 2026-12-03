<?php

declare(strict_types=1);

namespace Core\Database\Schema;

use Closure;
use LogicException;

/**
 * Logique commune de modification de tables existantes (ALTER TABLE),
 * partagée par les trois SchemaBuilder. Chaque moteur fournit ses propres
 * compileAlter() et compileDrop*().
 *
 * Utilisée à travers MySqlAlterations / PostgresAlterations / SqliteAlterations.
 */
trait AltersTables
{
    /**
     * Modifie une table existante SANS la recréer : les données sont conservées.
     *
     *   $schema->table('users', function (Blueprint $table): void {
     *       $table->string('phone', 20)->nullable();      // ajoute une colonne
     *       $table->string('name', 150)->change();        // modifie une colonne
     *       $table->renameColumn('login', 'username');    // renomme
     *       $table->dropColumn('legacy_flag');            // supprime
     *       $table->index(['phone']);                     // ajoute un index
     *   });
     *
     * @param Closure(Blueprint): void $callback
     */
    public function table(string $table, Closure $callback): void
    {
        $blueprint = new Blueprint($table);
        $callback($blueprint);

        $this->assertAlterable($blueprint);

        // Tout est compilé AVANT d'exécuter quoi que ce soit : si une
        // opération est non supportée (exception), rien n'a été modifié.
        foreach ($this->compileAlter($blueprint) as $statement) {
            $this->connection->statement($statement);
        }
    }

    public function rename(string $from, string $to): void
    {
        $this->connection->statement(
            'ALTER TABLE ' . $this->wrap($from) . ' RENAME TO ' . $this->wrap($to)
        );
    }

    /**
     * @return list<string>
     */
    abstract private function compileAlter(Blueprint $blueprint): array;

    abstract private function compileDropIndex(string $table, string $name): string;

    abstract private function compileDropUnique(string $table, string $name): string;

    abstract private function compileDropForeign(string $table, string $name): string;

    /**
     * true si le moteur refuse d'ajouter une colonne NOT NULL sans défaut
     * même sur une table vide (SQLite).
     */
    abstract private function requiresDefaultEvenIfEmpty(): bool;

    abstract private function wrap(string $identifier): string;

    /**
     * Ajouter une colonne NOT NULL sans valeur par défaut à une table qui
     * contient déjà des lignes est impossible : que mettre dans les lignes
     * existantes ? On échoue explicitement avec la marche à suivre plutôt que
     * de laisser le moteur produire une erreur (ou pire, des valeurs implicites).
     */
    private function assertAlterable(Blueprint $blueprint): void
    {
        $table = $blueprint->getTable();
        $isEmpty = null;

        foreach ($blueprint->getColumns() as $column) {
            if ($column->isChange() && ($column->primary || $column->autoIncrement)) {
                throw new LogicException(
                    "Modifier la clé primaire / l'auto-incrément de « {$table}.{$column->name} » "
                    . "n'est pas supporté par change()."
                );
            }

            if (
                $column->isChange()
                || $column->isNullable()
                || $column->hasDefault()
                || $column->isUseCurrent()
                || $column->autoIncrement
            ) {
                continue;
            }

            if (!$this->requiresDefaultEvenIfEmpty()) {
                $isEmpty ??= $this->connection->selectOne(
                    'SELECT 1 FROM ' . $this->wrap($table) . ' LIMIT 1'
                ) === null;

                if ($isEmpty) {
                    continue;
                }
            }

            throw new LogicException(
                "Impossible d'ajouter la colonne NOT NULL « {$column->name} » à « {$table} » sans valeur par défaut. "
                . "Utilisez ->nullable() ou ->default(...), puis (si besoin) remplissez les lignes existantes "
                . "et resserrez avec ->nullable(false)->change()."
            );
        }
    }

    /**
     * Commandes drop/ *rename*, exécutées dans l'ordre où elles ont été
     * déclarées (à vous de placer dropForeign avant dropColumn, etc.).
     *
     * @return list<string>
     */
    private function compileCommands(Blueprint $blueprint): array
    {
        $table = $blueprint->getTable();
        $alter = 'ALTER TABLE ' . $this->wrap($table) . ' ';
        $result = [];

        foreach ($blueprint->getCommands() as $command) {
            $name = $command['name'];

            $result[] = match ($command['type']) {
                'dropColumn' => $alter . 'DROP COLUMN ' . $this->wrap($name),
                'renameColumn' => $alter . 'RENAME COLUMN ' . $this->wrap($name)
                    . ' TO ' . $this->wrap($command['to'] ?? ''),
                'dropIndex' => $this->compileDropIndex($table, $name),
                'dropUnique' => $this->compileDropUnique($table, $name),
                'dropForeign' => $this->compileDropForeign($table, $name),
                default => throw new LogicException("Commande inconnue : {$command['type']}"),
            };
        }

        return $result;
    }
}