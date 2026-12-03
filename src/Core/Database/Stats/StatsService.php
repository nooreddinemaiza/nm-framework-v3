<?php

declare(strict_types=1);

namespace Core\Database\Stats;

use Core\Database\Crud\CrudConfig;
use Core\Database\Model;
use Closure;

final class StatsService
{
    /** @var list<string> */
    private array $excluded = [];

    /** @var list<string> */
    private array $filterable = [];

    private string $dateColumn = 'created_at';

    private string $defaultPeriod = 'last_30_days';

    private int $cacheTtl = 0;

    private bool $withTrashed = false;

    private ?string $timezone = null;

    /** @var array<string, bool> */
    private array $columnCache = [];

    /** @param class-string<Model> $model */
    public function __construct(private readonly string $model)
    {
    }

    public function model(): string
    {
        return $this->model;
    }

    public function dateColumn(string $column): self
    {
        $this->assertIdentifier($column);
        $this->dateColumn = $column;

        return $this;
    }

    /** @param list<string> $columns */
    public function exclude(array $columns): self
    {
        foreach ($columns as $column) {
            $this->assertIdentifier($column);
        }
        $this->excluded = array_values(array_unique([...$this->excluded, ...$columns]));

        return $this;
    }

    /** @param list<string> $columns */
    public function filterable(array $columns): self
    {
        foreach ($columns as $column) {
            $this->assertIdentifier($column);
        }
        $this->filterable = array_values(array_unique([...$this->filterable, ...$columns]));

        return $this;
    }

    public function cache(int $ttlSeconds): self
    {
        if ($ttlSeconds < 0) {
            throw new InvalidStatsDefinition('Le TTL du cache ne peut pas être négatif.');
        }
        $this->cacheTtl = $ttlSeconds;

        return $this;
    }

    public function defaultPeriod(string $period): self
    {
        $this->defaultPeriod = $period;

        return $this;
    }

    public function withTrashed(bool $withTrashed = true): self
    {
        $this->withTrashed = $withTrashed;

        return $this;
    }

    public function timezone(string $timezone): self
    {
        $this->timezone = $timezone;

        return $this;
    }

    public function defaultPeriodValue(): string
    {
        return $this->defaultPeriod;
    }

    public function cacheTtl(): int
    {
        return $this->cacheTtl;
    }

    public function usesTrashed(): bool
    {
        return $this->withTrashed;
    }

    public function dateColumnValue(): string
    {
        return $this->dateColumn;
    }

    public function timezoneValue(): ?string
    {
        if ($this->timezone !== null) {
            return $this->timezone;
        }

        return function_exists('env')
            ? (string) env('APP_TIMEZONE', date_default_timezone_get())
            : date_default_timezone_get();
    }

    /** @return list<string> */
    public function excluded(): array
    {
        return $this->excluded;
    }

    /** @return list<string> */
    public function filterableColumns(): array
    {
        return array_values(array_diff($this->filterable, $this->excluded));
    }

    public function assertColumn(string $column, bool $allowExcluded = false): void
    {
        if (in_array($column, $this->excluded, true) && !$allowExcluded) {
            throw new InvalidStatsDefinition("La colonne « {$column} » est exclue des statistiques.");
        }
        if (!$this->hasColumn($column)) {
            throw new InvalidStatsDefinition("La colonne « {$column} » n'existe pas dans le modèle {$this->model}.");
        }
    }

    public function canFilter(string $column): bool
    {
        return in_array($column, $this->filterable, true) && !in_array($column, $this->excluded, true);
    }

    private function hasColumn(string $column): bool
    {
        if (!array_key_exists($column, $this->columnCache)) {
            $config = new CrudConfig($this->model);
            $this->columnCache[$column] = $config->hasColumn($column);
        }

        return $this->columnCache[$column];
    }

    private function assertIdentifier(string $column): void
    {
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $column) !== 1) {
            throw new InvalidStatsDefinition("Nom de colonne invalide : {$column}.");
        }
    }
}
