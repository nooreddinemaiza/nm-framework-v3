<?php

declare(strict_types=1);

namespace Core\Database\Seeder;

use RuntimeException;

final class SeedingException extends RuntimeException
{
    public static function unknownTable(string $table): self
    {
        return new self("Table inconnue : « {$table} ».");
    }

    public static function unsupportedDriver(string $driver): self
    {
        return new self("Pilote PDO non supporté par la génération automatique : « {$driver} » (mysql, pgsql, sqlite).");
    }

    /**
     * @param list<string> $tables
     */
    public static function dependencyCycle(array $tables): self
    {
        return new self(
            'Cycle de clés étrangères impossible à rompre (aucune colonne nullable dans la boucle) entre : '
            . implode(', ', $tables) . '.'
        );
    }

    /**
     * @param list<string> $columns
     */
    public static function uniqueExhausted(string $table, array $columns, int $attempts): self
    {
        return new self(sprintf(
            'Impossible de générer une valeur unique pour %s(%s) après %d tentatives : '
            . 'espace de valeurs épuisé, valeur imposée par override() ou clé étrangère à usage unique sans assez de lignes parentes.',
            $table,
            implode(', ', $columns),
            $attempts
        ));
    }

    public static function emptyReference(string $table, string $column, string $referencedTable, bool $selfReference): self
    {
        if ($selfReference) {
            return new self(
                "{$table}.{$column} référence sa propre table et n'est pas nullable : la première ligne n'a aucun parent possible. "
                . "Insérez une ligne racine à la main (ou rendez la colonne nullable) avant de lancer la génération."
            );
        }

        return new self(
            "{$table}.{$column} référence « {$referencedTable} » qui est vide et ne peut pas être remplie automatiquement "
            . "(table exclue ou clé non nullable sans parent disponible)."
        );
    }

    public static function deferredNeedsPrimaryKey(string $table, string $column): self
    {
        return new self(
            "Le cycle de clés étrangères passant par {$table}.{$column} est rompu en deux temps (NULL puis UPDATE), "
            . "ce qui exige une clé primaire à colonne unique sur « {$table} »."
        );
    }
}
