<?php

declare(strict_types=1);

namespace Core\Database\Crud;

use Closure;
use Core\Database\Connection;
use Core\Database\Grammar\GrammarInterface;
use Core\Database\Model;
use Core\Database\QueryBuilder;
use DateTimeImmutable;
use PDO;
use PDOException;

/**
 * Configuration CRUD d'UN modèle (donc d'UNE table : celle de Model::getTable()).
 *
 * Règles de visibilité / écriture :
 *  - exclude()   : champs jamais renvoyés par present() et jamais utilisables
 *                  en recherche / tri / filtre. Ils ne sont écrits que s'ils
 *                  figurent AUSSI dans fillable() (ex. « password » : masqué en
 *                  lecture mais enregistrable à la création).
 *  - fillable()  : liste blanche d'écriture. Vide = tous les champs sauf exclus
 *                  et champs protégés.
 *  - immutable() : écrits à la création uniquement, jamais à la mise à jour.
 *  - Toujours protégés (jamais écrits via le CRUD) : clé primaire, created_at,
 *                  updated_at, deleted_at (gérés par le modèle / QueryBuilder).
 *  - rules()     : règles de validation déclaratives (required, min, max, in, regex,
 *                  unique...), exécutées par CrudRules.
 *  - scope()     : filtres nommés réutilisables (onglets « Actifs », « Suspendus »...).
 *  - systemField(): colonne marquant les enregistrements SYSTÈME (défaut « is_system »).
 *                  Détectée automatiquement : si la table n'a pas cette colonne,
 *                  hasSystem() vaut false et rien n'est protégé. Un enregistrement
 *                  système n'est ni modifiable ni supprimable via le CRUD.
 *
 * Cette classe ne contient aucune logique d'exécution : elle décrit, et donne
 * accès au modèle (requêtes) pour les services CrudService / CrudStatistics /
 * CrudPurger / CrudSeeder.
 */
final class CrudConfig
{
    private const IDENTIFIER = '/^[A-Za-z_][A-Za-z0-9_]*$/';

    /** Valeurs (en minuscules) considérées comme « faux » pour le drapeau système. */
    private const FALSY = ['', '0', 'f', 'false', 'n', 'no', 'off'];

    /** @var list<string> */
    private array $excluded = [];

    /** @var list<string> */
    private array $fillable = [];

    /** @var list<string> */
    private array $immutable = [];

    /** @var list<string> */
    private array $required = [];

    /** @var list<string> */
    private array $searchable = [];

    /** @var list<string> */
    private array $sortable = [];

    /** @var list<string> */
    private array $filterable = [];

    /** @var array<string, mixed> Valeurs ou Closure(): mixed appliquées à la création. */
    private array $defaults = [];

    /** @var array<string, list<string|Closure>> */
    private array $rules = [];

    /** @var array<string, array{label: string, callback: Closure}> */
    private array $scopes = [];

    private ?string $systemColumn = 'is_system';

    /** @var array<string, bool> */
    private array $columnCache = [];

    private int $perPage = 15;

    private int $maxPerPage = 100;

    private ?string $defaultSort = null;

    private bool $strict = false;

    private ?string $driver = null;

    /**
     * @param class-string<Model> $model
     */
    public function __construct(private readonly string $model)
    {
        if (!is_subclass_of($model, Model::class)) {
            throw CrudException::invalidModel($model);
        }
    }

    // --- Déclaration fluide -------------------------------------------------------------

    /**
     * @param list<string> $fields
     */
    public function exclude(array $fields): self
    {
        $this->excluded = $this->merge($this->excluded, $fields);

        return $this;
    }

    /**
     * @param list<string> $fields
     */
    public function fillable(array $fields): self
    {
        $this->fillable = $this->merge($this->fillable, $fields);

        return $this;
    }

    /**
     * @param list<string> $fields
     */
    public function immutable(array $fields): self
    {
        $this->immutable = $this->merge($this->immutable, $fields);

        return $this;
    }

    /**
     * @param list<string> $fields
     */
    public function required(array $fields): self
    {
        $this->required = $this->merge($this->required, $fields);

        return $this;
    }

    /**
     * @param list<string> $fields
     */
    public function searchable(array $fields): self
    {
        $this->searchable = $this->merge($this->searchable, $fields);

        return $this;
    }

    /**
     * @param list<string> $fields
     */
    public function sortable(array $fields): self
    {
        $this->sortable = $this->merge($this->sortable, $fields);

        return $this;
    }

    /**
     * @param list<string> $fields
     */
    public function filterable(array $fields): self
    {
        $this->filterable = $this->merge($this->filterable, $fields);

        return $this;
    }

    /**
     * Valeurs appliquées à la création quand le champ est absent des données.
     * Une Closure est évaluée à chaque création : ['uuid' => fn () => bin2hex(random_bytes(8))].
     *
     * @param array<string, mixed> $defaults
     */
    public function defaults(array $defaults): self
    {
        $this->defaults = [...$this->defaults, ...$defaults];

        return $this;
    }

    /**
     * Règles de validation déclaratives par champ (voir CrudRules). Les appels
     * successifs s'additionnent.
     *
     *   ->rules(['email' => ['required', 'email', 'unique'], 'age' => ['integer', 'min:18']])
     *
     * @param array<string, string|Closure|list<string|Closure>> $rules
     */
    public function rules(array $rules): self
    {
        foreach ($rules as $field => $list) {
            $field = (string) $field;

            if (preg_match(self::IDENTIFIER, $field) !== 1) {
                throw CrudException::invalidField($this->modelName(), $field, 'nom de champ invalide pour une règle');
            }

            foreach (is_array($list) ? $list : [$list] as $rule) {
                if ($rule instanceof Closure) {
                    $this->rules[$field][] = $rule;
                } elseif (is_string($rule) && $rule !== '' && !in_array($rule, $this->rules[$field] ?? [], true)) {
                    $this->rules[$field][] = $rule;
                }
            }
        }

        return $this;
    }

    /**
     * Scope nommé : filtre prédéfini applicable à la liste (paramètre « scope »).
     *
     *   ->scope('actifs', fn (QueryBuilder $q) => $q->where('active', '=', 1), 'Actifs')
     *
     * @param Closure(QueryBuilder): mixed $callback
     */
    public function scope(string $name, Closure $callback, ?string $label = null): self
    {
        if (preg_match('/^[a-z][a-z0-9_-]*$/', $name) !== 1) {
            throw CrudException::notSupported("Nom de scope invalide : {$name} (minuscules, chiffres, - et _).");
        }

        $this->scopes[$name] = ['label' => $label ?? ucfirst(str_replace(['_', '-'], ' ', $name)), 'callback' => $callback];

        return $this;
    }

    /**
     * Colonne qui marque un enregistrement comme « système » (défaut : is_system).
     * Passer null désactive complètement la protection.
     */
    public function systemField(?string $column = 'is_system'): self
    {
        if ($column !== null && preg_match(self::IDENTIFIER, $column) !== 1) {
            throw CrudException::invalidField($this->modelName(), $column, 'nom de colonne système invalide');
        }

        $this->systemColumn = $column;

        return $this;
    }

    public function perPage(int $perPage, ?int $max = null): self
    {
        $this->perPage = max(1, $perPage);
        $this->maxPerPage = max($this->perPage, $max ?? $this->maxPerPage);

        return $this;
    }

    /**
     * Tri par défaut, syntaxe « -created_at » (DESC) ou « name » (ASC),
     * plusieurs critères séparés par des virgules.
     */
    public function defaultSort(string $sort): self
    {
        $this->defaultSort = $sort;

        return $this;
    }

    /**
     * strict = true : un champ interdit / un tri ou filtre invalide lève une
     * CrudException. strict = false (défaut) : ils sont ignorés silencieusement.
     */
    public function strict(bool $strict = true): self
    {
        $this->strict = $strict;

        return $this;
    }

    // --- Lecture de la configuration ---------------------------------------------------------

    /**
     * @return class-string<Model>
     */
    public function model(): string
    {
        return $this->model;
    }

    public function modelName(): string
    {
        $pos = strrpos($this->model, '\\');

        return $pos === false ? $this->model : substr($this->model, $pos + 1);
    }

    public function table(): string
    {
        $model = $this->model;

        return $model::getTable();
    }

    public function primaryKey(): string
    {
        $model = $this->model;

        return $model::getPrimaryKey();
    }

    public function usesSoftDeletes(): bool
    {
        $model = $this->model;

        return $model::usesSoftDeletes();
    }

    public function usesTimestamps(): bool
    {
        $model = $this->model;

        return $model::usesTimestamps();
    }

    public function createdAtColumn(): string
    {
        $model = $this->model;

        return $model::CREATED_AT;
    }

    public function updatedAtColumn(): string
    {
        $model = $this->model;

        return $model::UPDATED_AT;
    }

    public function deletedAtColumn(): string
    {
        $model = $this->model;

        return $model::DELETED_AT;
    }

    /** @return list<string> */
    public function getExcluded(): array
    {
        return $this->excluded;
    }

    /** @return list<string> */
    public function getFillable(): array
    {
        return $this->fillable;
    }

    /** @return list<string> */
    public function getImmutable(): array
    {
        return $this->immutable;
    }

    /** @return list<string> */
    public function getRequired(): array
    {
        return $this->required;
    }

    /** @return list<string> */
    public function getSearchable(): array
    {
        return $this->searchable;
    }

    /** @return list<string> */
    public function getSortable(): array
    {
        return $this->sortable;
    }

    /** @return list<string> */
    public function getFilterable(): array
    {
        return $this->filterable;
    }

    /** @return array<string, mixed> */
    public function getDefaults(): array
    {
        return $this->defaults;
    }

    public function isStrict(): bool
    {
        return $this->strict;
    }

    /**
     * @return array<string, list<string|Closure>>
     */
    public function getRules(): array
    {
        return $this->rules;
    }

    /**
     * @return array<string, array{label: string, callback: Closure}>
     */
    public function getScopes(): array
    {
        return $this->scopes;
    }

    public function hasScope(string $name): bool
    {
        return isset($this->scopes[$name]);
    }

    /**
     * Applique le scope nommé à la requête. Retourne false s'il n'existe pas.
     */
    public function applyScope(QueryBuilder $query, string $name): bool
    {
        if (!isset($this->scopes[$name])) {
            return false;
        }

        ($this->scopes[$name]['callback'])($query);

        return true;
    }

    // --- Enregistrements système ----------------------------------------------------------------------

    /**
     * Nom de la colonne « système » configurée (même si la table ne l'a pas).
     */
    public function systemColumn(): ?string
    {
        return $this->systemColumn;
    }

    /**
     * Ce modèle possède-t-il des enregistrements système ? Vrai si une colonne
     * système est configurée ET existe réellement dans la table (détection
     * automatique, mise en cache). Les tables sans cette colonne ne sont pas concernées.
     */
    public function hasSystem(): bool
    {
        return $this->systemColumn !== null && $this->hasColumn($this->systemColumn);
    }

    /**
     * La ligne est-elle un enregistrement système ? (1, true, « true », « t », « yes »...)
     * Toujours false pour une table sans colonne système.
     *
     * @param Model|array<string, mixed> $source
     */
    public function isSystem(Model|array $source): bool
    {
        if (!$this->hasSystem()) {
            return false;
        }

        $column = (string) $this->systemColumn;
        $value = $source instanceof Model ? $source->getAttribute($column) : ($source[$column] ?? null);

        return self::isTruthy($value);
    }

    /**
     * Retire de la requête les enregistrements système (sans effet si la table n'en a pas).
     * Comparaison portable (MySQL, PostgreSQL, SQLite) : fonctionne que la colonne soit
     * un entier, un booléen natif ou NULL.
     */
    public function excludeSystem(QueryBuilder $query): void
    {
        if ($this->hasSystem()) {
            $query->whereRaw($this->systemSql(false));
        }
    }

    /**
     * Ne garde que les enregistrements système (sans effet si la table n'en a pas :
     * dans ce cas la requête reste inchangée, testez hasSystem() avant).
     */
    public function onlySystem(QueryBuilder $query): void
    {
        if ($this->hasSystem()) {
            $query->whereRaw($this->systemSql(true));
        }
    }

    /**
     * La colonne existe-t-elle dans la table du modèle ? (introspection du schéma,
     * mise en cache pour la durée de vie de la configuration.)
     */
    public function hasColumn(string $column): bool
    {
        if (preg_match(self::IDENTIFIER, $column) !== 1) {
            return false;
        }

        return $this->columnCache[$column] ??= $this->lookupColumn($column);
    }

    /**
     * Champs gérés par le modèle : jamais écrits via le CRUD.
     *
     * @return list<string>
     */
    public function protectedFields(): array
    {
        $fields = [$this->primaryKey()];

        if ($this->usesTimestamps()) {
            $fields[] = $this->createdAtColumn();
            $fields[] = $this->updatedAtColumn();
        }

        if ($this->usesSoftDeletes()) {
            $fields[] = $this->deletedAtColumn();
        }

        return $fields;
    }

    // --- Règles d'écriture -----------------------------------------------------------------------

    public function isWritable(string $field, bool $creating): bool
    {
        if (!preg_match(self::IDENTIFIER, $field) || in_array($field, $this->protectedFields(), true)) {
            return false;
        }

        // Le drapeau système ne s'écrit qu'à la création ET s'il est explicitement dans fillable()
        // (ex. seed d'un compte « root ») : jamais déduit, jamais modifiable ensuite.
        if ($field === $this->systemColumn) {
            return $creating && in_array($field, $this->fillable, true);
        }

        if (!$creating && in_array($field, $this->immutable, true)) {
            return false;
        }

        if ($this->fillable !== []) {
            return in_array($field, $this->fillable, true);
        }

        return !in_array($field, $this->excluded, true);
    }

    /**
     * Sépare les données entrantes en champs acceptés / refusés.
     *
     * @param array<string, mixed> $data
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    public function splitWritable(array $data, bool $creating): array
    {
        $accepted = [];
        $rejected = [];

        foreach ($data as $field => $value) {
            $field = (string) $field;

            if ($this->isWritable($field, $creating)) {
                $accepted[$field] = $value;
            } else {
                $rejected[] = $field;
            }
        }

        return [$accepted, $rejected];
    }

    /**
     * Complète les champs absents avec les valeurs par défaut configurées.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function applyDefaults(array $data): array
    {
        foreach ($this->defaults as $field => $default) {
            if (!array_key_exists($field, $data)) {
                $data[$field] = $default instanceof Closure ? $default() : $default;
            }
        }

        return $data;
    }

    /**
     * Champs obligatoires absents (ou null / chaîne vide).
     *
     * @param array<string, mixed> $data
     * @return list<string>
     */
    public function missingRequired(array $data): array
    {
        $missing = [];

        foreach ($this->required as $field) {
            if (!array_key_exists($field, $data) || $data[$field] === null || $data[$field] === '') {
                $missing[] = $field;
            }
        }

        return $missing;
    }

    // --- Règles de lecture ------------------------------------------------------------------------

    /**
     * Représentation publique : retire les champs exclus ET les attributs
     * $hidden du modèle.
     *
     * @param Model|array<string, mixed> $source
     * @return array<string, mixed>
     */
    public function present(Model|array $source): array
    {
        $model = $this->model;
        $attributes = $source instanceof Model ? $source->toArray() : $source;
        $hidden = array_flip([...$this->excluded, ...$model::getHidden()]);

        return array_diff_key($attributes, $hidden);
    }

    public function isSearchable(string $field): bool
    {
        return $this->isQueryable($field, $this->searchable);
    }

    public function isSortable(string $field): bool
    {
        return $this->isQueryable($field, $this->sortable);
    }

    public function isFilterable(string $field): bool
    {
        return $this->isQueryable($field, $this->filterable);
    }

    /**
     * Normalise un tri : "-created_at,name" | ['-created_at', 'name'] | ['name' => 'desc'].
     *
     * @param string|array<int|string, string>|null $sort
     * @return list<array{0: string, 1: 'ASC'|'DESC'}>
     */
    public function parseSort(string|array|null $sort): array
    {
        $sort ??= $this->defaultSort;

        if ($sort === null || $sort === '' || $sort === []) {
            return [];
        }

        $criteria = [];

        if (is_string($sort)) {
            foreach (explode(',', $sort) as $part) {
                $criteria[] = $this->parseSortPart(trim($part));
            }
        } else {
            foreach ($sort as $key => $value) {
                $criteria[] = is_string($key)
                    ? [$key, strtoupper((string) $value) === 'DESC' ? 'DESC' : 'ASC']
                    : $this->parseSortPart(trim((string) $value));
            }
        }

        $valid = [];

        foreach ($criteria as [$field, $direction]) {
            if ($field === '' || !$this->isSortable($field)) {
                if ($this->strict && $field !== '') {
                    throw CrudException::invalidField($this->modelName(), $field, 'tri non autorisé');
                }

                continue;
            }

            $valid[] = [$field, $direction];
        }

        return $valid;
    }

    public function clampPerPage(?int $perPage): int
    {
        return max(1, min($perPage ?? $this->perPage, $this->maxPerPage));
    }

    // --- Accès au modèle ------------------------------------------------------------------------------

    /**
     * Requête de modèle (lignes hydratées, soft delete déjà géré par le modèle).
     */
    public function newQuery(): QueryBuilder
    {
        $model = $this->model;

        return $model::query();
    }

    /**
     * Requête NON hydratée (tableaux associatifs) pour statistiques / agrégats.
     * Applique le filtre soft delete du modèle comme newQuery().
     */
    public function newRawQuery(bool $withTrashed = false): QueryBuilder
    {
        $base = $this->newQuery();
        $query = (new QueryBuilder($base->getConnection(), $base->getGrammar()))->table($this->table());

        if ($this->usesSoftDeletes()) {
            $query->useSoftDeletes($this->deletedAtColumn());

            if ($withTrashed) {
                $query->withTrashed();
            }
        }

        return $query;
    }

    public function connection(): Connection
    {
        return $this->newQuery()->getConnection();
    }

    public function grammar(): GrammarInterface
    {
        return $this->newQuery()->getGrammar();
    }

    /**
     * Nom du pilote : « mysql », « pgsql » ou « sqlite » (mis en cache).
     */
    public function driver(): string
    {
        return $this->driver ??= (string) $this->connection()->getPdo()->getAttribute(PDO::ATTR_DRIVER_NAME);
    }

    /**
     * Horodatage « maintenant » pour les opérations en masse qui contournent
     * le modèle (updateWhere, insertMany...).
     */
    public function now(): string
    {
        return (new DateTimeImmutable())->format('Y-m-d H:i:s');
    }

    // --- Interne ----------------------------------------------------------------------------------------

    /**
     * @param list<string> $allowed
     */
    private function isQueryable(string $field, array $allowed): bool
    {
        if (!preg_match(self::IDENTIFIER, $field) || in_array($field, $this->excluded, true)) {
            return false;
        }

        return $allowed === [] || in_array($field, $allowed, true);
    }

    /**
     * @return array{0: string, 1: 'ASC'|'DESC'}
     */
    private function parseSortPart(string $part): array
    {
        if (str_starts_with($part, '-')) {
            return [substr($part, 1), 'DESC'];
        }

        return [ltrim($part, '+'), 'ASC'];
    }

    private static function isTruthy(mixed $value): bool
    {
        return !in_array(strtolower(trim((string) (is_bool($value) ? (int) $value : $value))), self::FALSY, true);
    }

    /**
     * Fragment SQL « la ligne est (ou n'est pas) système », sans paramètre lié.
     * Le nom de colonne est validé par IDENTIFIER avant d'être injecté.
     */
    private function systemSql(bool $system): string
    {
        $column = (string) $this->systemColumn;
        $quoted = $this->driver() === 'mysql' ? "`{$column}`" : "\"{$column}\"";
        $text = $this->driver() === 'mysql' ? 'CHAR' : 'TEXT';
        $falsy = "'" . implode("','", self::FALSY) . "'";
        $isFalse = "LOWER(COALESCE(CAST({$quoted} AS {$text}), '0')) IN ({$falsy})";

        return $system ? "NOT ({$isFalse})" : "({$isFalse})";
    }

    private function lookupColumn(string $column): bool
    {
        $pdo = $this->connection()->getPdo();
        $table = $this->table();

        try {
            if ($this->driver() === 'sqlite') {
                if (preg_match(self::IDENTIFIER, $table) !== 1) {
                    return false;
                }

                $statement = $pdo->query('PRAGMA table_info("' . $table . '")');

                foreach ($statement === false ? [] : $statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    if (strcasecmp((string) ($row['name'] ?? ''), $column) === 0) {
                        return true;
                    }
                }

                return false;
            }

            $schema = $this->driver() === 'pgsql' ? 'current_schema()' : 'DATABASE()';
            $statement = $pdo->prepare(
                "SELECT 1 FROM information_schema.columns WHERE table_schema = {$schema} AND table_name = ? AND column_name = ? LIMIT 1"
            );
            $statement->execute([$table, $column]);

            return $statement->fetchColumn() !== false;
        } catch (PDOException) {
            return false;
        }
    }

    /**
     * @param list<string> $current
     * @param list<string> $extra
     * @return list<string>
     */
    private function merge(array $current, array $extra): array
    {
        return array_values(array_unique([...$current, ...array_map('strval', $extra)]));
    }
}
