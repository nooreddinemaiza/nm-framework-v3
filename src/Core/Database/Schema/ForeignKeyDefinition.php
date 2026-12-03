<?php

declare(strict_types=1);

namespace Core\Database\Schema;

use LogicException;

/**
 * Représente une contrainte FOREIGN KEY à part entière (avec table/colonne
 * cible et actions ON DELETE / ON UPDATE), à ne pas confondre avec
 * Blueprint::foreignId() qui ne fait que créer une colonne bigint unsigned
 * sans référence. Les deux se combinent :
 *
 *   $table->foreignId('user_id');
 *   $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
 *
 * ou plus court via Blueprint::foreignIdFor().
 */
final class ForeignKeyDefinition
{
    private string $referencedColumn = 'id';

    private ?string $referencedTable = null;

    private ?string $onDeleteAction = null;

    private ?string $onUpdateAction = null;

    private ?string $constraintName = null;

    public function __construct(private readonly string $column)
    {
    }

    public function references(string $column): static
    {
        $this->referencedColumn = $column;

        return $this;
    }

    public function on(string $table): static
    {
        $this->referencedTable = $table;

        return $this;
    }

    public function onDelete(string $action): static
    {
        $this->onDeleteAction = $this->normalizeAction($action);

        return $this;
    }

    public function onUpdate(string $action): static
    {
        $this->onUpdateAction = $this->normalizeAction($action);

        return $this;
    }

    /** Raccourcis pour les actions les plus courantes. */
    public function cascadeOnDelete(): static
    {
        return $this->onDelete('cascade');
    }

    public function nullOnDelete(): static
    {
        return $this->onDelete('set null');
    }

    public function restrictOnDelete(): static
    {
        return $this->onDelete('restrict');
    }

    /**
     * Nom explicite de la contrainte ; sinon un nom déterministe
     * `{table}_{colonne}_foreign` est généré par le SchemaBuilder.
     */
    public function name(string $name): static
    {
        $this->constraintName = $name;

        return $this;
    }

    public function getColumn(): string
    {
        return $this->column;
    }

    public function getReferencedColumn(): string
    {
        return $this->referencedColumn;
    }

    public function getReferencedTable(): string
    {
        if ($this->referencedTable === null) {
            throw new LogicException(
                "La clé étrangère sur la colonne '{$this->column}' doit préciser une table cible via ->on('table')."
            );
        }

        return $this->referencedTable;
    }

    public function getOnDelete(): ?string
    {
        return $this->onDeleteAction;
    }

    public function getOnUpdate(): ?string
    {
        return $this->onUpdateAction;
    }

    public function getConstraintName(string $table): string
    {
        return $this->constraintName ?? $table . '_' . $this->column . '_foreign';
    }

    private function normalizeAction(string $action): string
    {
        return match (strtolower(trim($action))) {
            'cascade'                => 'CASCADE',
            'set null', 'setnull'    => 'SET NULL',
            'restrict'               => 'RESTRICT',
            'no action', 'noaction'  => 'NO ACTION',
            default                  => strtoupper(trim($action)),
        };
    }
}