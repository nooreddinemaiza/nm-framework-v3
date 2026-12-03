<?php

declare(strict_types=1);

namespace Core\Database\Stats\Admin;

use Closure;
use Core\Database\Stats\Aggregate;
use Core\Database\Stats\Granularity;
use InvalidArgumentException;

final class StatsWidget
{
    /** @var array<string, string> */
    private array $labels = [];

    /** @var array<string, array{operator: string, value: mixed}> */
    private array $conditions = [];

    private Aggregate $aggregate = Aggregate::Count;

    private ?string $column = null;

    private ?string $groupColumn = null;

    private Granularity $granularity = Granularity::Day;

    private bool $compare = false;

    private int $top = 20;

    private bool $withOthers = false;

    private string $nullLabel = 'Non défini';

    private ?Closure $custom = null;

    private ?int $cacheTtl = null;

    private function __construct(
        private readonly string $key,
        private readonly string $label,
        private readonly string $type,
    ) {
        if (preg_match('/^[a-z][a-z0-9_-]*$/', $key) !== 1) {
            throw new InvalidArgumentException("Identifiant de widget invalide : {$key}.");
        }
    }

    public static function kpi(string $key, string $label): self
    {
        return new self($key, $label, 'kpi');
    }

    public static function timeSeries(string $key, string $label): self
    {
        return new self($key, $label, 'timeseries');
    }

    public static function breakdown(string $key, string $label): self
    {
        return new self($key, $label, 'breakdown');
    }

    public function count(): self
    {
        return $this->aggregate(Aggregate::Count);
    }

    public function countDistinct(string $column): self
    {
        return $this->aggregate(Aggregate::CountDistinct, $column);
    }

    public function sum(string $column): self
    {
        return $this->aggregate(Aggregate::Sum, $column);
    }

    public function avg(string $column): self
    {
        return $this->aggregate(Aggregate::Avg, $column);
    }

    public function min(string $column): self
    {
        return $this->aggregate(Aggregate::Min, $column);
    }

    public function max(string $column): self
    {
        return $this->aggregate(Aggregate::Max, $column);
    }

    public function custom(Closure $callback): self
    {
        $this->custom = $callback;

        return $this;
    }

    public function cache(int $ttlSeconds): self
    {
        if ($ttlSeconds < 0) {
            throw new InvalidArgumentException('Le TTL du cache ne peut pas être négatif.');
        }
        $this->cacheTtl = $ttlSeconds;

        return $this;
    }

    public function where(string $column, mixed $value): self
    {
        return $this->filter($column, 'eq', $value);
    }

    public function filter(string $column, string $operator, mixed $value = null): self
    {
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $column) !== 1) {
            throw new InvalidArgumentException("Nom de filtre invalide : {$column}.");
        }
        if (!in_array($operator, ['eq', 'in', 'between', 'null', 'not_null', 'boolean'], true)) {
            throw new InvalidArgumentException("Opérateur de filtre invalide : {$operator}.");
        }
        $this->conditions[$column] = ['operator' => $operator, 'value' => $value];

        return $this;
    }

    public function groupBy(string $column): self
    {
        $this->groupColumn = $column;

        return $this;
    }

    public function granularity(Granularity $granularity): self
    {
        $this->granularity = $granularity;

        return $this;
    }

    public function compareToPrevious(bool $compare = true): self
    {
        $this->compare = $compare;

        return $this;
    }

    /** @param array<string|int, string> $labels */
    public function labels(array $labels): self
    {
        $this->labels = array_map('strval', $labels);

        return $this;
    }

    public function top(int $limit): self
    {
        if ($limit < 1 || $limit > 500) {
            throw new InvalidArgumentException('Le top doit être compris entre 1 et 500.');
        }
        $this->top = $limit;

        return $this;
    }

    public function withOthers(bool $enabled = true): self
    {
        $this->withOthers = $enabled;

        return $this;
    }

    public function nullLabel(string $label): self
    {
        $this->nullLabel = $label;

        return $this;
    }

    public function key(): string { return $this->key; }
    public function label(): string { return $this->label; }
    public function type(): string { return $this->type; }
    public function aggregateType(): Aggregate { return $this->aggregate; }
    public function column(): ?string { return $this->column; }
    public function groupColumn(): ?string { return $this->groupColumn; }
    public function granularityValue(): Granularity { return $this->granularity; }
    public function compares(): bool { return $this->compare; }
    public function topLimit(): int { return $this->top; }
    public function includesOthers(): bool { return $this->withOthers; }
    public function nullLabelValue(): string { return $this->nullLabel; }
    /** @return array<string, string> */
    public function labelMap(): array { return $this->labels; }
    /** @return array<string, array{operator: string, value: mixed}> */
    public function conditions(): array { return $this->conditions; }
    public function customCallback(): ?Closure { return $this->custom; }
    public function cacheTtl(): ?int { return $this->cacheTtl; }

    private function aggregate(Aggregate $aggregate, ?string $column = null): self
    {
        if ($column !== null && preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $column) !== 1) {
            throw new InvalidArgumentException("Nom de colonne invalide : {$column}.");
        }
        $this->aggregate = $aggregate;
        $this->column = $column;

        return $this;
    }
}
