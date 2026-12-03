<?php

declare(strict_types=1);

namespace Core\Database\Stats;

use Core\Database\Stats\Admin\StatsResource;
use Core\Database\Stats\Admin\StatsWidget;
use Core\Database\Model;
use Core\Database\QueryBuilder;
use DateInterval;

final class StatsEngine
{
    private const MAX_GROUPS = 500;
    private const MAX_POINTS = 1000;

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function calculate(StatsResource $resource, StatsWidget $widget, array $input = []): array
    {
        $service = Stats::fresh($resource->model());
        $configure = $resource->configureCallback();
        if ($configure !== null) {
            $configure($service);
        }
        $period = Period::fromInput($input, $service->defaultPeriodValue(), $service->timezoneValue());
        $granularity = isset($input['granularity'])
            ? Granularity::tryFrom((string) $input['granularity']) ?? throw new InvalidPeriod('Granularité invalide.')
            : $widget->granularityValue();
        $filters = $this->filters($service, $widget, $input);
        $definition = [
            $widget->type(),
            $widget->label(),
            $widget->aggregateType()->value,
            $widget->column(),
            $widget->groupColumn(),
            $widget->labelMap(),
            $widget->conditions(),
            $widget->compares(),
            $widget->topLimit(),
            $widget->includesOthers(),
            $widget->nullLabelValue(),
            $this->customMetricVersion($widget),
            $service->dateColumnValue(),
            $service->excluded(),
            $service->usesTrashed(),
            $service->timezoneValue(),
        ];
        $cacheKey = $resource->slug() . ':' . $resource->model() . ':' . $widget->key() . ':'
            . json_encode([$definition, $period->toArray(), $granularity->value, $filters, $input['compare'] ?? null, $input['top'] ?? null], JSON_THROW_ON_ERROR);
        $cache = Stats::cache();
        $callback = fn(): array => $this->calculateUncached($resource, $service, $widget, $period, $granularity, $filters, $input);

        return $cache === null
            ? $callback()
            : $cache->remember($cacheKey, $widget->cacheTtl() ?? $service->cacheTtl(), $callback);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function metadata(StatsResource $resource, array $input = []): array
    {
        return [
            'slug' => $resource->slug(),
            'label' => $resource->plural(),
            'widgets' => array_map(static fn(StatsWidget $widget): array => [
                'key' => $widget->key(),
                'label' => $widget->label(),
                'type' => $widget->type(),
            ], $resource->widgetsList()),
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function calculateUncached(
        StatsResource $resource,
        StatsService $service,
        StatsWidget $widget,
        Period $period,
        Granularity $granularity,
        array $filters,
        array $input,
    ): array {
        $base = [
            'type' => $widget->type(),
            'key' => $widget->key(),
            'label' => $widget->label(),
            'period' => $period->toArray(),
        ];

        if ($widget->customCallback() !== null) {
            $value = ($widget->customCallback())($resource->model(), $period, $filters, $input);
            return $base + ['value' => $value];
        }

        $this->validateWidget($service, $widget);
        $result = match ($widget->type()) {
            'kpi' => $this->kpiResult($base, $resource->model(), $service, $widget, $period, $filters),
            'timeseries' => $this->timeSeriesResult($base, $resource->model(), $service, $widget, $period, $granularity, $filters),
            'breakdown' => $this->breakdownResult($base, $resource->model(), $service, $widget, $period, $filters, $input),
            default => throw new InvalidStatsDefinition('Type de widget inconnu.'),
        };

        if ($widget->type() === 'kpi' && ($widget->compares() || filter_var($input['compare'] ?? false, FILTER_VALIDATE_BOOL))) {
            if (!$resource->enabled('compare')) {
                throw new InvalidStatsDefinition('La comparaison est désactivée pour cette ressource.');
            }
            $previous = $this->aggregate($resource->model(), $service, $widget, $period->previous(), $filters);
            $current = $result['value'];
            $delta = $current === null || $previous === null ? null : $current - $previous;
            $result += [
                'previous' => $previous,
                'delta' => $delta,
                'delta_percent' => $previous === null || (float) $previous === 0.0 || $delta === null
                    ? null
                    : round(($delta / $previous) * 100, 2),
                'trend' => $delta === null ? 'flat' : ($delta > 0 ? 'up' : ($delta < 0 ? 'down' : 'flat')),
            ];
        }

        return $result;
    }

    private function kpiResult(array $base, string $model, StatsService $service, StatsWidget $widget, Period $period, array $filters): array
    {
        $value = $this->aggregate($model, $service, $widget, $period, $filters);
        $empty = $value === null || (in_array($widget->aggregateType(), [Aggregate::Count, Aggregate::CountDistinct], true) && $value === 0);

        return $base + ['value' => $value, 'empty' => $empty];
    }

    private function timeSeriesResult(array $base, string $model, StatsService $service, StatsWidget $widget, Period $period, Granularity $granularity, array $filters): array
    {
        $series = $this->timeseries($model, $service, $widget, $period, $granularity, $filters);

        return $base + [
            'granularity' => $granularity->value,
            'points' => $series['points'],
            'empty' => $series['empty'],
        ];
    }

    private function breakdownResult(array $base, string $model, StatsService $service, StatsWidget $widget, Period $period, array $filters, array $input): array
    {
        $groups = $this->breakdown($model, $service, $widget, $period, $filters, $input);

        return $base + ['groups' => $groups, 'empty' => $groups === []];
    }

    private function validateWidget(StatsService $service, StatsWidget $widget): void
    {
        if ($widget->column() !== null) {
            $service->assertColumn($widget->column());
        }
        if ($widget->type() === 'timeseries') {
            $service->assertColumn($service->dateColumnValue());
        }
        if ($widget->type() === 'breakdown') {
            if ($widget->groupColumn() === null) {
                throw new InvalidStatsDefinition("La colonne de groupement du widget {$widget->key()} n'est pas définie.");
            }
            $service->assertColumn($widget->groupColumn());
        }
    }

    /**
     * @param array<string, array{operator: string, value: mixed}> $filters
     */
    private function aggregate(string $model, StatsService $service, StatsWidget $widget, Period $period, array $filters): int|float|null
    {
        $query = $this->query($model, $service, $period, $filters);
        $column = $widget->column();
        if ($widget->aggregateType() === Aggregate::Count) {
            return $query->count();
        }
        if ($column === null) {
            throw new InvalidStatsDefinition("La métrique {$widget->key()} exige une colonne.");
        }
        if ($widget->aggregateType() === Aggregate::CountDistinct) {
            $wrapped = $query->getGrammar()->wrapIdentifier($column);
            $query->setColumns(["COUNT(DISTINCT {$wrapped}) AS aggregate"]);
            $row = $query->first();
            return (int) ($this->attribute($row, 'aggregate') ?? 0);
        }

        $value = match ($widget->aggregateType()) {
            Aggregate::Sum => $query->sum($column),
            Aggregate::Avg => $query->avg($column),
            Aggregate::Min => $query->min($column),
            Aggregate::Max => $query->max($column),
            default => throw new InvalidStatsDefinition('Agrégat non pris en charge.'),
        };

        if ($value === null || !is_numeric($value)) {
            return null;
        }

        return match ($widget->aggregateType()) {
            Aggregate::Avg => (float) $value,
            Aggregate::Sum, Aggregate::Min, Aggregate::Max => str_contains((string) $value, '.') || stripos((string) $value, 'e') !== false
                ? (float) $value
                : (int) $value,
            default => (int) $value,
        };
    }

    /**
     * @param array<string, array{operator: string, value: mixed}> $filters
     * @return array{points: list<array{t: string, v: int|float}>, empty: bool}
     */
    private function timeseries(string $model, StatsService $service, StatsWidget $widget, Period $period, Granularity $granularity, array $filters): array
    {
        $query = $this->query($model, $service, $period, $filters);
        $expression = StatsDateGrammar::bucket($query->getGrammar(), $query->getConnection()->getPdo()->getAttribute(\PDO::ATTR_DRIVER_NAME), $service->dateColumnValue(), $granularity);
        $aggregate = $this->aggregateExpression($query, $widget);
        $query->setColumns(["{$expression} AS t", "{$aggregate} AS v"]);
        $rows = $query->groupByRaw($expression)->orderBy('t')->limit(self::MAX_POINTS + 1)->get();
        if (count($rows) > self::MAX_POINTS) {
            throw new InvalidStatsDefinition('La série dépasse la limite de 1000 points.');
        }
        $values = [];
        foreach ($rows as $row) {
            $values[(string) $this->attribute($row, 't')] = $this->numeric($this->attribute($row, 'v'), $widget->aggregateType());
        }
        $points = [];
        foreach ($this->periodBuckets($period, $granularity) as $bucket) {
            $points[] = ['t' => $bucket, 'v' => $values[$bucket] ?? 0];
        }

        return ['points' => $points, 'empty' => $rows === []];
    }

    /**
     * @param array<string, array{operator: string, value: mixed}> $filters
     * @param array<string, mixed> $input
     * @return list<array{k: string|null, label: string, v: int|float}>
     */
    private function breakdown(string $model, StatsService $service, StatsWidget $widget, Period $period, array $filters, array $input): array
    {
        $requestedTop = filter_var($input['top'] ?? $widget->topLimit(), FILTER_VALIDATE_INT);
        if ($requestedTop === false || $requestedTop < 1 || $requestedTop > self::MAX_GROUPS) {
            throw new InvalidPeriod('Le paramètre top doit être compris entre 1 et 500.');
        }
        $query = $this->query($model, $service, $period, $filters);
        $column = (string) $widget->groupColumn();
        $wrapped = $query->getGrammar()->wrapIdentifier($column);
        $query->setColumns([$wrapped . ' AS k', $this->aggregateExpression($query, $widget) . ' AS v']);
        $query->groupBy($column)->orderBy('v', 'DESC')->limit(self::MAX_GROUPS + 1);
        $rows = $query->get();
        if (count($rows) > self::MAX_GROUPS) {
            throw new InvalidStatsDefinition('Le groupement dépasse la limite de 500 valeurs.');
        }
        $groups = [];
        $other = 0;
        $top = $requestedTop;
        foreach ($rows as $index => $row) {
            $key = $this->attribute($row, 'k');
            $value = $this->numeric($this->attribute($row, 'v'), $widget->aggregateType());
            if ($index >= $top && $widget->includesOthers()) {
                $other += $value;
                continue;
            }
            if ($index >= $top) {
                break;
            }
            $textKey = $key === null ? null : (string) $key;
            $groups[] = [
                'k' => $textKey,
                'label' => $key === null
                    ? $widget->nullLabelValue()
                    : ($widget->labelMap()[$textKey] ?? $textKey),
                'v' => $value,
            ];
        }
        if ($widget->includesOthers() && count($rows) > $top) {
            $groups[] = ['k' => 'others', 'label' => 'Autres', 'v' => $other];
        }

        return $groups;
    }

    /**
     * @param array<string, array{operator: string, value: mixed}> $filters
     */
    private function query(string $model, StatsService $service, Period $period, array $filters): QueryBuilder
    {
        $service->assertColumn($service->dateColumnValue());
        /** @var QueryBuilder $query */
        $query = $model::query();
        if ($service->usesTrashed() && $model::usesSoftDeletes()) {
            $query->withTrashed();
        }
        $date = $service->dateColumnValue();
        $query->where($date, '>=', $period->from->format('Y-m-d H:i:s'))
            ->where($date, '<', $period->to->format('Y-m-d H:i:s'));
        foreach ($filters as $column => $filter) {
            $service->assertColumn($column);
            switch ($filter['operator']) {
                case 'eq':
                    if (!is_scalar($filter['value']) && $filter['value'] !== null) {
                        throw new InvalidPeriod("Le filtre « {$column} » doit être une valeur scalaire.");
                    }
                    $query->where($column, '=', $filter['value']);
                    break;
                case 'boolean':
                    $boolean = filter_var($filter['value'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                    if ($boolean === null) {
                        throw new InvalidPeriod("Le filtre « {$column} » doit être booléen.");
                    }
                    $query->where($column, '=', $boolean);
                    break;
                case 'in':
                    if (!is_array($filter['value']) || $filter['value'] === [] || count($filter['value']) > 50
                        || count(array_filter($filter['value'], static fn(mixed $value): bool => !is_scalar($value) && $value !== null)) > 0) {
                        throw new InvalidPeriod("Le filtre « {$column} » doit contenir entre 1 et 50 valeurs scalaires.");
                    }
                    $query->whereIn($column, $filter['value']);
                    break;
                case 'between':
                    if (!is_array($filter['value']) || count($filter['value']) !== 2
                        || count(array_filter($filter['value'], static fn(mixed $value): bool => !is_scalar($value) && $value !== null)) > 0) {
                        throw new InvalidPeriod("Le filtre « {$column} » doit contenir deux bornes.");
                    }
                    $query->whereBetween($column, array_values($filter['value']));
                    break;
                case 'null':
                    $query->whereNull($column);
                    break;
                case 'not_null':
                    $query->whereNotNull($column);
                    break;
                default:
                    throw new InvalidPeriod('Opérateur de filtre invalide.');
            }
        }

        return $query;
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, array{operator: string, value: mixed}>
     */
    private function filters(StatsService $service, StatsWidget $widget, array $input): array
    {
        $filters = $widget->conditions();
        $requestedFilters = $input['filter'] ?? [];
        if (!is_array($requestedFilters)) {
            throw new InvalidPeriod('Les filtres doivent être fournis sous forme de tableau.');
        }
        foreach ($requestedFilters as $column => $value) {
            if (!is_string($column) || !$service->canFilter($column)) {
                throw new InvalidPeriod('Colonne de filtre non déclarée ou exclue.');
            }
            if (is_array($value) && isset($value['operator'])) {
                $operator = (string) $value['operator'];
                if (!in_array($operator, ['in', 'between', 'null', 'not_null', 'boolean', 'eq'], true)) {
                    throw new InvalidPeriod('Opérateur de filtre invalide.');
                }
                $filters[$column] = ['operator' => $operator, 'value' => $value['value'] ?? null];
            } else {
                $filters[$column] = ['operator' => 'eq', 'value' => $value];
            }
        }
        foreach ($filters as $column => $filter) {
            $service->assertColumn($column);
        }

        return $filters;
    }

    private function aggregateExpression(QueryBuilder $query, StatsWidget $widget): string
    {
        $column = $widget->column();
        if ($widget->aggregateType() === Aggregate::Count) {
            return 'COUNT(*)';
        }
        if ($column === null) {
            throw new InvalidStatsDefinition("La métrique {$widget->key()} exige une colonne.");
        }
        $column = $query->getGrammar()->wrapIdentifier($column);

        return match ($widget->aggregateType()) {
            Aggregate::CountDistinct => "COUNT(DISTINCT {$column})",
            Aggregate::Sum => "SUM({$column})",
            Aggregate::Avg => "AVG({$column})",
            Aggregate::Min => "MIN({$column})",
            Aggregate::Max => "MAX({$column})",
            default => throw new InvalidStatsDefinition('Agrégat non pris en charge.'),
        };
    }

    /**
     * @param array<string, array{operator: string, value: mixed}> $filters
     */
    private function periodBuckets(Period $period, Granularity $granularity): array
    {
        $current = $period->from;
        if ($granularity === Granularity::Week) {
            $current = $current->modify('monday this week');
        } elseif ($granularity === Granularity::Month) {
            $current = $current->modify('first day of this month');
        } elseif ($granularity === Granularity::Year) {
            $current = $current->setDate((int) $current->format('Y'), 1, 1);
        }
        $points = [];
        $interval = match ($granularity) {
            Granularity::Hour => new DateInterval('PT1H'),
            Granularity::Day => new DateInterval('P1D'),
            Granularity::Week => new DateInterval('P7D'),
            Granularity::Month => new DateInterval('P1M'),
            Granularity::Year => new DateInterval('P1Y'),
        };
        while ($current < $period->to) {
            if (count($points) >= self::MAX_POINTS) {
                throw new InvalidStatsDefinition('La période dépasse la limite de 1000 points pour cette granularité.');
            }
            $points[] = match ($granularity) {
                Granularity::Hour => $current->format('Y-m-d H:00:00'),
                Granularity::Day, Granularity::Week, Granularity::Month, Granularity::Year => $current->format('Y-m-d'),
            };
            $current = $current->add($interval);
        }

        return $points;
    }

    private function attribute(mixed $row, string $key): mixed
    {
        return $row instanceof Model ? $row->getAttribute($key) : (is_array($row) ? ($row[$key] ?? null) : null);
    }

    private function numeric(mixed $value, Aggregate $aggregate): int|float
    {
        if (!is_numeric($value)) {
            return 0;
        }

        if ($aggregate === Aggregate::Avg || str_contains((string) $value, '.') || stripos((string) $value, 'e') !== false) {
            return (float) $value;
        }

        return (int) $value;
    }

    private function customMetricVersion(StatsWidget $widget): ?string
    {
        $callback = $widget->customCallback();
        if ($callback === null) {
            return null;
        }
        $reflection = new \ReflectionFunction($callback);

        return implode(':', [
            (string) $reflection->getFileName(),
            (string) $reflection->getStartLine(),
            (string) $reflection->getEndLine(),
        ]);
    }
}
