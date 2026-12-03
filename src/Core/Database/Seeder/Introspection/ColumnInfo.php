<?php

declare(strict_types=1);

namespace Core\Database\Seeder\Introspection;

/**
 * Colonne telle qu'elle existe réellement en base (lue par SchemaInspector).
 *
 * $type est normalisé quel que soit le moteur : varchar, char, text, integer,
 * bigint, smallint, tinyint, decimal, float, double, boolean, date, time,
 * datetime, timestamp, year, json, uuid, enum, blob ou other.
 */
final class ColumnInfo
{
    /**
     * @param list<string> $enumValues Valeurs autorisées quand $type === 'enum'.
     */
    public function __construct(
        public readonly string $name,
        public readonly string $type,
        public readonly bool $nullable,
        public readonly bool $hasDefault,
        public readonly bool $primary = false,
        public readonly bool $autoIncrement = false,
        public readonly bool $generated = false,
        public readonly bool $unsigned = false,
        public readonly ?int $length = null,
        public readonly ?int $precision = null,
        public readonly ?int $scale = null,
        public readonly array $enumValues = [],
    ) {
    }
}
