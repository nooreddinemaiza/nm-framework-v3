<?php

declare(strict_types=1);

namespace Core\Database\Crud;

use Core\Database\QueryBuilder;
use DateInterval;
use DateTimeImmutable;

/**
 * Statistiques d'un modèle. Utilise des requêtes NON hydratées (tableaux) via
 * CrudConfig::newRawQuery(), donc le filtre soft delete du modèle s'applique.
 *
 *   $stats = Crud::for(User::class)->stats();
 *   $stats->overview();
 *   $stats->countBy('role');
 *   $stats->timeline('month', '2026-01-01', '2026-12-31');
 *   $stats->onlyTrashed()->count();
 *
 * Les paramètres $where sont des égalités simples ['champ' => valeur|null],
 * limitées aux champs non exclus (et à filterable() s'il est défini).
 *
 * Seules les expressions de période de timeline() dépendent du SGBD
 * (MySQL / MariaDB, PostgreSQL, SQLite) ; elles sont isolées dans bucketExpression().
 */
final class CrudStatistics
{
    private const PERIODS = ['day', 'week', 'month', 'year'];

    /** 'without' (défaut) | 'with' | 'only' */
    private string $trashed = 'without';

    public function __construct(private readonly CrudConfig $config)
    {
    }

    // --- Portée corbeille (retournent une copie) ---------------------------------------------

    /** Inclut les lignes soft-deleted. */
    public function withTrashed(): self
    {
        $clone = clone $this;
        $clone->trashed = 'with';

        return $clone;
    }

    /** Ne considère que les lignes soft-deleted. */
    public function onlyTrashed(): self
    {
        $clone = clone $this;
        $clone->trashed = 'only';

        return $clone;
    }

    // --- Compteurs -----------------------------------------------------------------------------------

    /**
     * @param array<string, mixed> $where
     */
    public function count(array $where = []): int
    {
        return $this->query($where)->count();
    }

    /**
     * Nombre de lignes dans la corbeille (0 si le modèle n'utilise pas le soft delete).
     *
     * @param array<string, mixed> $where
     */
    public function countTrashed(array $where = []): int
    {
        if (!$this->config->usesSoftDeletes()) {
            return 0;
        }

        return $this->onlyTrashed()->count($where);
    }

    /**
     * Lignes créées depuis $days jours.
     *
     * @param array<string, mixed> $where
     */
    public function createdSince(int $days, ?string $dateColumn = null, array $where = []): int
    {
        $column = $this->dateColumn($dateColumn);

        return $this->query($where)->where($column, '>=', $this->daysAgo(max(0, $days)))->count();
    }

    /**
     * Nombre de valeurs NULL d'une colonne.
     *
     * @param array<string, mixed> $where
     */
    public function nullCount(string $column, array $where = []): int
    {
        return $this->query($where)->whereNull($this->column($column))->count();
    }

    // --- Agrégats numériques ------------------------------------------------------------------------------

    /**
     * @param array<string, mixed> $where
     */
    public function sum(string $column, array $where = []): int|float
    {
        return $this->number($this->query($where)->sum($this->column($column)));
    }

    /**
     * @param array<string, mixed> $where
     */
    public function avg(string $column, array $where = []): ?float
    {
        $value = $this->query($where)->avg($this->column($column));

        return $value === null ? null : (float) $value;
    }

    /**
     * @param array<string, mixed> $where
     */
    public function min(string $column, array $where = []): mixed
    {
        return $this->query($where)->min($this->column($column));
    }

    /**
     * @param array<string, mixed> $where
     */
    public function max(string $column, array $where = []): mixed
    {
        return $this->query($where)->max($this->column($column));
    }

    /**
     * @param array<string, mixed> $where
     * @return array{count: int, min: mixed, max: mixed, avg: float|null, sum: int|float}
     */
    public function summary(string $column, array $where = []): array
    {
        return [
            'count' => $this->query($where)->count($this->column($column)),
            'min'   => $this->min($column, $where),
            'max'   => $this->max($column, $where),
            'avg'   => $this->avg($column, $where),
            'sum'   => $this->sum($column, $where),
        ];
    }

    // --- Répartitions -------------------------------------------------------------------------------------------

    /**
     * Répartition des lignes par valeur d'un champ, de la plus fréquente à la moins fréquente.
     *
     * @param array<string, mixed> $where
     * @return list<array{value: mixed, total: int, percent: float}>
     */
    public function countBy(string $field, ?int $limit = null, array $where = []): array
    {
        $field = $this->column($field);
        $grand = $this->count($where);

        $query = $this->query($where)
            ->select($field)
            ->selectRaw('COUNT(*) AS total')
            ->groupBy($field)
            ->orderBy('total', 'DESC');

        if ($limit !== null) {
            $query->limit(max(1, $limit));
        }

        $result = [];

        foreach ($query->get() as $row) {
            $total = (int) $row['total'];
            $result[] = [
                'value'   => $row[$field] ?? null,
                'total'   => $total,
                'percent' => $grand > 0 ? round($total / $grand * 100, 2) : 0.0,
            ];
        }

        return $result;
    }

    /**
     * Valeurs présentes plusieurs fois dans un champ (NULL ignoré).
     *
     * @param array<string, mixed> $where
     * @return list<array{value: mixed, total: int}>
     */
    public function duplicates(string $field, int $limit = 50, array $where = []): array
    {
        $field = $this->column($field);

        $rows = $this->query($where)
            ->whereNotNull($field)
            ->select($field)
            ->selectRaw('COUNT(*) AS total')
            ->groupBy($field)
            ->havingRaw('COUNT(*) > 1')
            ->orderBy('total', 'DESC')
            ->limit(max(1, $limit))
            ->get();

        return array_map(
            static fn (array $row): array => ['value' => $row[$field] ?? null, 'total' => (int) $row['total']],
            $rows
        );
    }

    // --- Évolution dans le temps ---------------------------------------------------------------------------------------

    /**
     * Nombre de lignes (ou somme d'une colonne) par période.
     *
     *   timeline('day', '2026-10-01', '2026-10-31')   // ['2026-10-01' => 4, '2026-10-02' => 0, ...]
     *   timeline('month', null, null, 'created_at', 'amount')
     *
     * Les périodes vides sont complétées par 0 pour day / month / year.
     * « week » : MySQL et PostgreSQL = semaines ISO (2026-W43), SQLite = %W (lundi, hors ISO strict).
     *
     * @param 'day'|'week'|'month'|'year' $period
     * @param array<string, mixed> $where
     * @return array<string|int, int|float> Clé = période, valeur = total.
     */
    public function timeline(
        string $period = 'day',
        ?string $from = null,
        ?string $to = null,
        ?string $dateColumn = null,
        ?string $sumColumn = null,
        array $where = [],
    ): array {
        if (!in_array($period, self::PERIODS, true)) {
            throw CrudException::notSupported('Période inconnue : ' . $period . ' (day, week, month, year).');
        }

        $column = $this->dateColumn($dateColumn);
        $grammar = $this->config->grammar();
        $value = $sumColumn === null
            ? 'COUNT(*)'
            : 'COALESCE(SUM(' . $grammar->wrapIdentifier($this->column($sumColumn)) . '), 0)';

        $query = $this->query($where);

        if ($from !== null) {
            $query->where($column, '>=', $from);
        }

        if ($to !== null) {
            $query->where($column, '<=', preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) ? $to . ' 23:59:59' : $to);
        }

        // On repart d'une liste de colonnes vide : sinon '*' resterait dans le SELECT d'un GROUP BY.
        $query->setColumns([]);
        $query->selectRaw($this->bucketExpression($column, $period) . ' AS bucket')
            ->selectRaw($value . ' AS total')
            ->groupBy('bucket')
            ->orderBy('bucket', 'ASC');

        $series = [];

        foreach ($query->get() as $row) {
            $series[(string) $row['bucket']] = $sumColumn === null ? (int) $row['total'] : $this->number($row['total']);
        }

        return $this->fillGaps($series, $period, $from, $to);
    }

    /**
     * Croissance : lignes créées sur les $days derniers jours vs les $days précédents.
     *
     * @param array<string, mixed> $where
     * @return array{current: int, previous: int, change: int, rate: float|null}
     */
    public function growth(int $days = 30, ?string $dateColumn = null, array $where = []): array
    {
        $days = max(1, $days);
        $column = $this->dateColumn($dateColumn);
        $currentStart = $this->daysAgo($days);

        $current = $this->query($where)->where($column, '>=', $currentStart)->count();
        $previous = $this->query($where)
            ->where($column, '>=', $this->daysAgo($days * 2))
            ->where($column, '<', $currentStart)
            ->count();

        return [
            'current'  => $current,
            'previous' => $previous,
            'change'   => $current - $previous,
            // null = pas de base de comparaison (période précédente vide).
            'rate'     => $previous > 0 ? round(($current - $previous) / $previous * 100, 2) : null,
        ];
    }

    // --- Vue d'ensemble ---------------------------------------------------------------------------------------------------------

    /**
     * @return array<string, mixed>
     */
    public function overview(): array
    {
        $overview = [
            'model'        => $this->config->modelName(),
            'table'        => $this->config->table(),
            'total'        => $this->count(),
            'soft_deletes' => $this->config->usesSoftDeletes(),
        ];

        if ($this->config->usesSoftDeletes()) {
            $overview['trashed'] = $this->countTrashed();
            $overview['with_trashed'] = $this->withTrashed()->count();
        }

        if ($this->config->usesTimestamps()) {
            $created = $this->config->createdAtColumn();
            $overview += [
                'created_today'   => $this->createdSince(0),
                'created_7_days'  => $this->createdSince(7),
                'created_30_days' => $this->createdSince(30),
                'first_created'   => $this->min($created),
                'last_created'    => $this->max($created),
                'growth_30_days'  => $this->growth(30),
            ];
        }

        return $overview;
    }

    // --- Interne ----------------------------------------------------------------------------------------------------------------------

    /**
     * @param array<string, mixed> $where
     */
    private function query(array $where = []): QueryBuilder
    {
        $query = $this->config->newRawQuery($this->trashed !== 'without');

        if ($this->trashed === 'only' && $this->config->usesSoftDeletes()) {
            $query->onlyTrashed();
        }

        foreach ($where as $field => $value) {
            $field = $this->column((string) $field);
            $value === null ? $query->whereNull($field) : $query->where($field, '=', is_bool($value) ? (int) $value : $value);
        }

        return $query;
    }

    /**
     * Valide un nom de colonne : identifiant simple, non exclu, autorisé par filterable().
     */
    private function column(string $column): string
    {
        if (!$this->config->isFilterable($column)) {
            throw CrudException::invalidField($this->config->modelName(), $column, 'colonne non autorisée pour les statistiques');
        }

        return $column;
    }

    private function dateColumn(?string $column): string
    {
        if ($column !== null) {
            return $this->column($column);
        }

        if (!$this->config->usesTimestamps()) {
            throw CrudException::notSupported(
                $this->config->modelName() . " n'a pas de timestamps : précisez la colonne de date."
            );
        }

        return $this->config->createdAtColumn();
    }

    private function daysAgo(int $days): string
    {
        return $days === 0
            ? (new DateTimeImmutable('today'))->format('Y-m-d H:i:s')
            : (new DateTimeImmutable("-{$days} days"))->format('Y-m-d H:i:s');
    }

    private function number(mixed $value): int|float
    {
        if ($value === null || $value === '') {
            return 0;
        }

        return str_contains((string) $value, '.') ? (float) $value : (int) $value;
    }

    /**
     * Expression SQL qui tronque une date à la période, selon le SGBD.
     */
    private function bucketExpression(string $column, string $period): string
    {
        $wrapped = $this->config->grammar()->wrapIdentifier($column);

        return match ($this->config->driver()) {
            'mysql'  => "DATE_FORMAT({$wrapped}, '" . [
                'day' => '%Y-%m-%d', 'week' => '%x-W%v', 'month' => '%Y-%m', 'year' => '%Y',
            ][$period] . "')",
            'pgsql'  => "TO_CHAR({$wrapped}, '" . [
                'day' => 'YYYY-MM-DD', 'week' => 'IYYY-"W"IW', 'month' => 'YYYY-MM', 'year' => 'YYYY',
            ][$period] . "')",
            'sqlite' => "strftime('" . [
                'day' => '%Y-%m-%d', 'week' => '%Y-W%W', 'month' => '%Y-%m', 'year' => '%Y',
            ][$period] . "', {$wrapped})",
            default  => throw CrudException::notSupported(
                'Statistiques par période non supportées pour le pilote « ' . $this->config->driver() . ' ».'
            ),
        };
    }

    /**
     * Ajoute les périodes sans ligne (valeur 0) entre le début et la fin.
     *
     * @param array<string, int|float> $series
     * @return array<string|int, int|float>
     */
    private function fillGaps(array $series, string $period, ?string $from, ?string $to): array
    {
        if ($period === 'week' || $series === [] && ($from === null || $to === null)) {
            return $series;
        }

        $format = ['day' => 'Y-m-d', 'month' => 'Y-m', 'year' => 'Y'][$period];
        $step = new DateInterval(['day' => 'P1D', 'month' => 'P1M', 'year' => 'P1Y'][$period]);
        $keys = array_map('strval', array_keys($series));

        $start = $from !== null ? new DateTimeImmutable($from) : $this->fromBucket((string) reset($keys), $period);
        $end = $to !== null ? new DateTimeImmutable($to) : $this->fromBucket((string) end($keys), $period);

        // Aligne le début sur le premier jour de la période pour éviter les débordements (31 -> mois suivant).
        $start = match ($period) {
            'month' => $start->modify('first day of this month'),
            'year'  => new DateTimeImmutable($start->format('Y') . '-01-01'),
            default => $start,
        };

        $filled = [];

        for ($current = $start, $guard = 0; $current <= $end && $guard < 5000; $current = $current->add($step), $guard++) {
            $key = $current->format($format);
            $filled[$key] = $series[$key] ?? 0;
        }

        return $filled;
    }

    private function fromBucket(string $bucket, string $period): DateTimeImmutable
    {
        return new DateTimeImmutable(match ($period) {
            'month' => $bucket . '-01',
            'year'  => $bucket . '-01-01',
            default => $bucket,
        });
    }
}
