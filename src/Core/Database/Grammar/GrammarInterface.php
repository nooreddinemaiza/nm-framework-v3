<?php

declare(strict_types=1);

namespace Core\Database\Grammar;

/**
 * GrammarInterface — compile une représentation structurée de requête
 * (construite et validée par WhereBuilder / JoinBuilder / QueryBuilder)
 * en SQL propre à un SGBD (MySQL, PostgreSQL, SQLite, ...).
 *
 * NOTE D'ÉVOLUTION PAR RAPPORT À LA VERSION INITIALE :
 * compileSelect() a été étendue avec $joins, $groupBy, $having et $distinct.
 * Sans ces paramètres, l'interface ne permettait de compiler que des
 * SELECT ... WHERE ... ORDER BY ... LIMIT/OFFSET, ce qui ne couvre pas les
 * besoins réels de QueryBuilder (jointures, agrégats groupés, etc.). Le
 * reste de l'interface (wrapIdentifier, compileInsert, compileUpdate,
 * compileDelete, compileWheres) est inchangé.
 */
interface GrammarInterface
{
    /**
     * Échappe un identifiant (table ou colonne) selon la convention du dialecte.
     * Supporte la notation "table.colonne" en échappant chaque segment séparément.
     * Les expressions complexes (fonctions, alias "AS", opérations arithmétiques,
     * CASE ...) sont déjà validées en amont par SqlValidator et sont laissées
     * telles quelles (elles ne sont pas des identifiants simples à échapper).
     */
    public function wrapIdentifier(string $identifier): string;

    /**
     * @param list<string> $columns Colonnes à sélectionner ; tableau vide = "*".
     * @param list<array<string, mixed>> $wheres Structures produites par WhereBuilder
     *        (mêmes clés que buildWhere()/buildWhereIn()/buildWhereBetween()/...).
     * @param list<array<string, mixed>> $joins Structures produites par JoinBuilder.
     * @param list<string> $groupBy
     * @param list<array{column?:string, direction?:string, type?:string, sql?:string}> $orders
     */
    public function compileSelect(
        string $table,
        array $columns,
        array $wheres,
        array $joins,
        array $groupBy,
        ?string $having,
        array $orders,
        ?int $limit,
        ?int $offset,
        bool $distinct = false,
        bool $forUpdate = false,
    ): string;

    /**
     * @param list<string> $columns
     */
    public function compileInsert(string $table, array $columns): string;

    /**
     * @param list<string> $columns
     * @param list<list<string>> $placeholders
     */
    public function compileInsertMany(string $table, array $columns, array $placeholders): string;

    /**
     * @param list<string> $columns
     * @param list<array<string, mixed>> $wheres
     */
    public function compileUpdate(string $table, array $columns, array $wheres): string;

    /**
     * @param list<array<string, mixed>> $wheres
     */
    public function compileDelete(string $table, array $wheres): string;

    /**
     * @param list<array<string, mixed>> $wheres
     */
    public function compileWheres(array $wheres): string;
}