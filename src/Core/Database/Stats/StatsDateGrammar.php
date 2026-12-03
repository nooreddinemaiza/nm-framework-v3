<?php

declare(strict_types=1);

namespace Core\Database\Stats;

use Core\Database\Grammar\GrammarInterface;

final class StatsDateGrammar
{
    public static function bucket(GrammarInterface $grammar, string $driver, string $column, Granularity $granularity): string
    {
        $wrapped = $grammar->wrapIdentifier($column);

        return match ($driver) {
            'mysql' => match ($granularity) {
                Granularity::Hour => "DATE_FORMAT({$wrapped}, '%Y-%m-%d %H:00:00')",
                Granularity::Day => "DATE_FORMAT({$wrapped}, '%Y-%m-%d')",
                Granularity::Week => "DATE_FORMAT(DATE_SUB({$wrapped}, INTERVAL WEEKDAY({$wrapped}) DAY), '%Y-%m-%d')",
                Granularity::Month => "DATE_FORMAT({$wrapped}, '%Y-%m-01')",
                Granularity::Year => "DATE_FORMAT({$wrapped}, '%Y-01-01')",
            },
            'sqlite' => match ($granularity) {
                Granularity::Hour => "strftime('%Y-%m-%d %H:00:00', {$wrapped})",
                Granularity::Day => "strftime('%Y-%m-%d', {$wrapped})",
                Granularity::Week => "date({$wrapped}, '-' || ((CAST(strftime('%w', {$wrapped}) AS INTEGER) + 6) % 7) || ' days')",
                Granularity::Month => "strftime('%Y-%m-01', {$wrapped})",
                Granularity::Year => "strftime('%Y-01-01', {$wrapped})",
            },
            'pgsql' => match ($granularity) {
                Granularity::Hour => "to_char(date_trunc('hour', {$wrapped}), 'YYYY-MM-DD HH24:00:00')",
                Granularity::Day => "to_char(date_trunc('day', {$wrapped}), 'YYYY-MM-DD')",
                Granularity::Week => "to_char(date_trunc('week', {$wrapped}), 'YYYY-MM-DD')",
                Granularity::Month => "to_char(date_trunc('month', {$wrapped}), 'YYYY-MM-01')",
                Granularity::Year => "to_char(date_trunc('year', {$wrapped}), 'YYYY-01-01')",
            },
            default => throw new InvalidStatsDefinition("SGBD non pris en charge pour les séries temporelles : {$driver}."),
        };
    }
}
