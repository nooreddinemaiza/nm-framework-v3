<?php

declare(strict_types=1);

namespace Core\Database\Schema;

final class ColumnDefinition
{
    private bool $nullable = false;

    private mixed $default = null;

    private bool $hasDefault = false;

    private bool $unique = false;

    private ?string $uniqueName = null;

    private bool $index = false;

    private ?string $indexName = null;

    private bool $unsigned = false;

    /** @var list<string> Valeurs autorisées quand $type === 'enum'. */
    private array $enumValues = [];

    private bool $useCurrent = false;

    private bool $useCurrentOnUpdate = false;

    private ?string $comment = null;
    private ?string $check = null;
    private ?string $generatedExpression = null;
    private bool $generatedStored = false;

    public function __construct(
        public readonly string $name,
        public readonly string $type,
        public readonly bool $primary = false,
        public readonly bool $autoIncrement = false,
    ) {
    }

    public function nullable(bool $nullable = true): static
    {
        $this->nullable = $nullable;

        return $this;
    }

    public function default(mixed $value): static
    {
        $this->default = $value;
        $this->hasDefault = true;

        return $this;
    }

    /**
     * Ajoute une contrainte UNIQUE sur cette colonne. $name permet de choisir
     * explicitement le nom de la contrainte plutôt que de laisser le
     * SchemaBuilder générer `{table}_{colonne}_unique`.
     */
    public function unique(bool $unique = true, ?string $name = null): static
    {
        $this->unique = $unique;
        $this->uniqueName = $name;

        return $this;
    }

    /**
     * Ajoute un index (non-unique) sur cette colonne. $name fonctionne comme
     * pour unique().
     */
    public function index(bool $index = true, ?string $name = null): static
    {
        $this->index = $index;
        $this->indexName = $name;

        return $this;
    }

    /**
     * Marque la colonne comme UNSIGNED (pertinent pour les types entiers, MySQL/MariaDB).
     * Les colonnes créées via Blueprint::foreignId() sont UNSIGNED par défaut ;
     * appeler ->unsigned(false) dessus donne une clé étrangère signée si le
     * besoin s'en fait sentir (ex : compatibilité avec une colonne id signée côté
     * système externe).
     */
    public function unsigned(bool $unsigned = true): static
    {
        $this->unsigned = $unsigned;

        return $this;
    }

    /**
     * Réservé à Blueprint::enum() : liste des valeurs autorisées, utilisée par
     * les SchemaBuilder pour générer un ENUM natif (MySQL) ou un CHECK IN (...)
     * (PostgreSQL, SQLite).
     *
     * @param list<string> $values
     */
    public function enumValues(array $values): static
    {
        $this->enumValues = $values;

        return $this;
    }

    /**
     * Positionne le défaut sur l'horodatage courant à la création
     * (DEFAULT CURRENT_TIMESTAMP). Pratique pour created_at.
     */
    public function useCurrent(bool $value = true): static
    {
        $this->useCurrent = $value;

        return $this;
    }

    /**
     * Rafraîchit automatiquement la colonne à l'horodatage courant à chaque
     * UPDATE. Uniquement supporté nativement par MySQL
     * (ON UPDATE CURRENT_TIMESTAMP) ; ignoré ailleurs, à gérer applicativement.
     */
    public function useCurrentOnUpdate(bool $value = true): static
    {
        $this->useCurrentOnUpdate = $value;

        return $this;
    }

    /**
     * Commentaire de colonne (supporté nativement par MySQL via COMMENT '...',
     * ignoré par les autres SchemaBuilder).
     */
    public function comment(string $text): static
    {
        $this->comment = $text;

        return $this;
    }

    public function check(string $expression): static
    {
        $expression = trim($expression);
        if ($expression === '') {
            throw new \InvalidArgumentException('A CHECK expression cannot be empty.');
        }
        $this->check = $expression;
        return $this;
    }

    public function generatedAs(string $expression, bool $stored = false): static
    {
        $expression = trim($expression);
        if ($expression === '') {
            throw new \InvalidArgumentException('A generated-column expression cannot be empty.');
        }
        $this->generatedExpression = $expression;
        $this->generatedStored = $stored;
        return $this;
    }

    public function getCheck(): ?string
    {
        return $this->check;
    }

    public function getGeneratedExpression(): ?string
    {
        return $this->generatedExpression;
    }

    public function isGeneratedStored(): bool
    {
        return $this->generatedStored;
    }

    public function isNullable(): bool
    {
        return $this->nullable;
    }

    public function hasDefault(): bool
    {
        return $this->hasDefault;
    }

    public function getDefault(): mixed
    {
        return $this->default;
    }

    public function isUnique(): bool
    {
        return $this->unique;
    }

    public function getUniqueName(): ?string
    {
        return $this->uniqueName;
    }

    public function isIndexed(): bool
    {
        return $this->index;
    }

    public function getIndexName(): ?string
    {
        return $this->indexName;
    }

    public function isUnsigned(): bool
    {
        return $this->unsigned;
    }

    /**
     * @return list<string>
     */
    public function getEnumValues(): array
    {
        return $this->enumValues;
    }

    public function isUseCurrent(): bool
    {
        return $this->useCurrent;
    }

    public function isUseCurrentOnUpdate(): bool
    {
        return $this->useCurrentOnUpdate;
    }

    public function getComment(): ?string
    {
        return $this->comment;
    }
    private bool $change = false;

    /**
     * Modifie une colonne EXISTANTE au lieu d'en ajouter une (à utiliser dans Schema::table()).
     * La colonne est redéfinie en entier : répétez nullable(), default(), unsigned()...
     */
    public function change(): static
    {
        $this->change = true;

        return $this;
    }

    public function isChange(): bool
    {
        return $this->change;
    }
}