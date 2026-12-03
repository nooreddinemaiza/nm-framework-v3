<?php

declare(strict_types=1);

namespace Core\Database\Schema;

use Closure;

interface SchemaBuilderInterface
{
    /**
     * @param Closure(Blueprint): void $callback
     */
    public function create(string $table, Closure $callback): void;

    public function drop(string $table): void;

    public function dropIfExists(string $table): void;

    public function hasTable(string $table): bool;

    /**
     * Supprime toutes les tables de la base courante (y compris, le cas
     * échéant, la table de suivi des migrations — c'est à l'appelant de
     * relancer les migrations ensuite si besoin). La gestion des contraintes
     * de clé étrangère (désactivation temporaire, CASCADE...) est à la charge
     * de l'implémentation : l'ordre des tables n'a pas d'importance ici.
     */
    public function dropAllTables(): void;

    /**
     * Vide toutes les tables de la base courante (structure conservée).
     * Réinitialise les compteurs d'auto-incrément lorsque le moteur le permet.
     */
    public function truncateAllTables(): void;

    public function createView(string $name, string $select): void;

    public function dropView(string $name): void;

    public function viewExists(string $name): bool;

    /** @param Closure(Blueprint): void $callback */
    public function table(string $table, Closure $callback): void;

    public function hasColumn(string $table, string $column): bool;

    public function rename(string $from, string $to): void;
    /**
     * Colonnes réelles de la table, indexées par nom.
     *
     * @return array<string, array{type: string, nullable: bool, default: ?string, primary: bool}>
     */
    public function getColumns(string $table): array;

    /**
     * Mode explicite : chaque closure reçoit un Blueprint de CETTE table.
     *  - $add    : colonnes à ajouter
     *  - $modify : colonnes à redéfinir (->change() est appliqué automatiquement)
     *  - $drop   : dropColumn(), renameColumn(), dropIndex()...
     *
     * @param (Closure(Blueprint): void)|null $add
     * @param (Closure(Blueprint): void)|null $modify
     * @param (Closure(Blueprint): void)|null $drop
     */
    public function alter(string $table, ?Closure $add = null, ?Closure $modify = null, ?Closure $drop = null): void;

    /**
     * Compare la définition souhaitée à la table réelle sans rien exécuter.
     *
     * @param Closure(Blueprint): void $desired
     * @return array{add: list<string>, change: array<string, list<string>>, drop: list<string>}
     */
    public function diff(string $table, Closure $desired, bool $dropMissing = false): array;

    /**
     * Applique le diff. Crée la table si elle n'existe pas. Retourne le même rapport que diff().
     *
     * @param Closure(Blueprint): void $desired
     * @return array{add: list<string>, change: array<string, list<string>>, drop: list<string>}
     */
    public function sync(string $table, Closure $desired, bool $dropMissing = false): array;
}