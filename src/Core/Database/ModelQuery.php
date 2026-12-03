<?php

declare(strict_types=1);

namespace Core\Database;

final class ModelQuery
{
    private bool $withTrashed = false;

    private bool $onlyTrashed = false;

    private ?string $softDeleteColumn = null;

    /**
     * @param class-string<Model> $modelClass
     */
    public function __construct(
        private readonly QueryBuilder $builder,
        private readonly string $modelClass,
    ) {
    }
    public function builder(): QueryBuilder
    {
        return $this->builder;
    }
    /**
     * Active le filtrage automatique des lignes soft-deleted pour cette requête.
     * Appelée par Model::query() quand le modèle a $softDeletes = true.
     */
    public function useSoftDeletes(string $column = 'deleted_at'): static
    {
        $this->softDeleteColumn = $column;

        return $this;
    }

    /**
     * Inclut les lignes soft-deleted en plus des lignes actives.
     */
    public function withTrashed(): static
    {
        $this->withTrashed = true;
        $this->onlyTrashed = false;

        return $this;
    }

    /**
     * Ne récupère que les lignes soft-deleted.
     */
    public function onlyTrashed(): static
    {
        $this->onlyTrashed = true;
        $this->withTrashed = false;

        return $this;
    }

    public function where(string $column, string $operator, mixed $value, string $boolean = 'AND'): static
    {
        $this->builder->where($column, $operator, $value, $boolean);

        return $this;
    }

    public function orWhere(string $column, string $operator, mixed $value): static
    {
        $this->builder->orWhere($column, $operator, $value);

        return $this;
    }

    /**
     * @param list<mixed> $values
     */
    public function whereIn(string $column, array $values, string $boolean = 'AND'): static
    {
        $this->builder->whereIn($column, $values, $boolean);

        return $this;
    }

    public function whereNull(string $column, string $boolean = 'AND'): static
    {
        $this->builder->whereNull($column, $boolean);

        return $this;
    }

    public function whereNotNull(string $column, string $boolean = 'AND'): static
    {
        $this->builder->whereNotNull($column, $boolean);

        return $this;
    }

    public function orderBy(string $column, string $direction = 'ASC'): static
    {
        $this->builder->orderBy($column, $direction);

        return $this;
    }

    public function limit(int $limit): static
    {
        $this->builder->limit($limit);

        return $this;
    }

    public function offset(int $offset): static
    {
        $this->builder->offset($offset);

        return $this;
    }

    public function count(): int
    {
        return $this->builderForExecution()->count();
    }

    /**
     * @return list<Model>
     */
    public function get(): array
    {
        return array_map($this->hydrate(...), $this->builderForExecution()->get());
    }

    public function first(): ?Model
    {
        $row = $this->builderForExecution()->first();

        return $row !== null ? $this->hydrate($row) : null;
    }

    public function paginate(int $page, int $perPage): Paginator
    {
        $page = max(1, $page);
        $builder = $this->builderForExecution();

        $total = $builder->count();

        $rows = (clone $builder)->limit($perPage)->offset(($page - 1) * $perPage)->get();
        $items = array_map($this->hydrate(...), $rows);

        return new Paginator($items, $total, $perPage, $page);
    }

    /**
     * Retourne le builder à utiliser pour l'exécution, avec la contrainte
     * de soft delete appliquée si nécessaire (sur un clone, pour ne pas
     * polluer la requête d'origine si elle est réutilisée).
     */
    private function builderForExecution(): QueryBuilder
    {
        if ($this->softDeleteColumn === null || $this->withTrashed) {
            return $this->builder;
        }

        $clone = clone $this->builder;

        if ($this->onlyTrashed) {
            $clone->whereNotNull($this->softDeleteColumn);
        } else {
            $clone->whereNull($this->softDeleteColumn);
        }

        return $clone;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): Model
    {
        $class = $this->modelClass;

        return $class::newFromRow($row);
    }
}