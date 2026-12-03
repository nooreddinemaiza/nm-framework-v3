<?php

declare(strict_types=1);

namespace Core\Database\Crud;

use Closure;
use Core\Database\Model;
use Core\Database\Paginator;
use Core\Database\QueryBuilder;
use Generator;

/**
 * Service CRUD d'un modèle. Tout passe par Model::query() / QueryBuilder :
 * aucun accès direct à PDO.
 *
 *   Crud::for(User::class)
 *       ->exclude(['password', 'remember_token'])
 *       ->fillable(['name', 'email', 'password', 'role'])
 *       ->immutable(['email'])
 *       ->required(['name', 'email'])
 *       ->searchable(['name', 'email'])
 *       ->sortable(['name', 'created_at']);
 *
 *   $user  = Crud::for(User::class)->create([...]);
 *   $page  = Crud::for(User::class)->paginatePresented(['search' => 'ali', 'sort' => '-created_at']);
 *
 * Opérations « modèle » (create, update, delete, restore, forceDelete,
 * duplicate, toggle) : déclenchent les hooks et passent par Model.
 * Opérations « en masse » (createMany, updateWhere, updateMany, deleteMany,
 * deleteWhere, restoreMany, forceDeleteMany, increment, decrement) : une seule
 * requête, sans hooks par ligne (le modèle n'est pas instancié).
 *
 * Garde-fous transversaux :
 *  - rules() : validation déclarative (unique, min, max, in, regex...) à create() / update().
 *    Désactivable ponctuellement avec withoutRules() (validation déjà faite en amont).
 *  - Enregistrements système (colonne is_system, voir CrudConfig::systemField()) : refus de
 *    modification / suppression, et exclusion silencieuse des opérations en masse.
 *  - update(..., $expectedVersion) : verrou optimiste sur updated_at.
 *  - audit() : journal des opérations (CrudAudit), consultable via auditor()->history().
 *  - exporter() / importer() : export en flux (cursor) et import CSV avec rapport par ligne.
 */
final class CrudService
{
    public const EVENTS = ['creating', 'created', 'updating', 'updated', 'deleting', 'deleted', 'restoring', 'restored'];

    private const COMPARISONS = [
        'gt'       => '>',
        'gte'      => '>=',
        'lt'       => '<',
        'lte'      => '<=',
        'like'     => 'LIKE',
        'not_like' => 'NOT LIKE',
    ];

    /** @var array<string, list<callable>> */
    private array $hooks = [];

    private ?CrudAudit $audit = null;

    private bool $validate = true;

    public function __construct(private readonly CrudConfig $config)
    {
    }

    // --- Configuration fluide (délègue à CrudConfig) ------------------------------------------

    public function config(): CrudConfig
    {
        return $this->config;
    }

    /** @param list<string> $fields */
    public function exclude(array $fields): self
    {
        $this->config->exclude($fields);

        return $this;
    }

    /** @param list<string> $fields */
    public function fillable(array $fields): self
    {
        $this->config->fillable($fields);

        return $this;
    }

    /** @param list<string> $fields */
    public function immutable(array $fields): self
    {
        $this->config->immutable($fields);

        return $this;
    }

    /** @param list<string> $fields */
    public function required(array $fields): self
    {
        $this->config->required($fields);

        return $this;
    }

    /** @param list<string> $fields */
    public function searchable(array $fields): self
    {
        $this->config->searchable($fields);

        return $this;
    }

    /** @param list<string> $fields */
    public function sortable(array $fields): self
    {
        $this->config->sortable($fields);

        return $this;
    }

    /** @param list<string> $fields */
    public function filterable(array $fields): self
    {
        $this->config->filterable($fields);

        return $this;
    }

    /** @param array<string, mixed> $defaults */
    public function defaults(array $defaults): self
    {
        $this->config->defaults($defaults);

        return $this;
    }

    public function perPage(int $perPage, ?int $max = null): self
    {
        $this->config->perPage($perPage, $max);

        return $this;
    }

    public function defaultSort(string $sort): self
    {
        $this->config->defaultSort($sort);

        return $this;
    }

    public function strict(bool $strict = true): self
    {
        $this->config->strict($strict);

        return $this;
    }

    /**
     * Règles de validation déclaratives (voir CrudRules) :
     *   ->rules(['email' => ['required', 'email', 'unique'], 'age' => ['integer', 'min:18']])
     *
     * @param array<string, string|Closure|list<string|Closure>> $rules
     */
    public function rules(array $rules): self
    {
        $this->config->rules($rules);

        return $this;
    }

    /**
     * Scope nommé utilisable dans list() / paginate() via le paramètre « scope ».
     *
     * @param Closure(QueryBuilder): mixed $callback
     */
    public function scope(string $name, Closure $callback, ?string $label = null): self
    {
        $this->config->scope($name, $callback, $label);

        return $this;
    }

    /**
     * Colonne des enregistrements système (défaut « is_system », null pour désactiver).
     */
    public function systemField(?string $column = 'is_system'): self
    {
        $this->config->systemField($column);

        return $this;
    }

    /**
     * Active le journal d'audit (idempotent). La table doit exister : CrudAudit::install().
     */
    public function audit(): self
    {
        if ($this->audit === null) {
            $this->audit = new CrudAudit($this->config);
            $this->audit->register($this);
        }

        return $this;
    }

    public function auditor(): ?CrudAudit
    {
        return $this->audit;
    }

    /**
     * Copie du service qui n'exécute plus les règles de validation (validation déjà
     * réalisée en amont, p. ex. sur les valeurs saisies avant casting / hash).
     */
    public function withoutRules(): self
    {
        $clone = clone $this;
        $clone->validate = false;

        return $clone;
    }

    /**
     * Valide sans écrire. Retourne les erreurs par champ (tableau vide = valide).
     *
     * @param array<string, mixed> $data
     * @return array<string, string>
     */
    public function validate(array $data, bool $creating = true, int|string|null $ignoreId = null): array
    {
        return (new CrudRules($this->config))->validate($data, $creating, $ignoreId);
    }

    /**
     * Enregistre un hook. Événements : creating, created, updating, updated,
     * deleting, deleted, restoring, restored.
     *
     *  - creating / updating : fn (array $data, ?Model $model): array|false|null
     *    retourne les données modifiées, null (inchangé) ou false (annule).
     *  - deleting / restoring : fn (Model $model): ?false — false annule.
     *  - created / updated / deleted / restored : fn (Model $model): void.
     */
    public function on(string $event, callable $callback): self
    {
        if (!in_array($event, self::EVENTS, true)) {
            throw CrudException::notSupported(
                "Événement CRUD inconnu : {$event} (attendus : " . implode(', ', self::EVENTS) . ').'
            );
        }

        $this->hooks[$event][] = $callback;

        return $this;
    }

    // --- Accès aux autres services --------------------------------------------------------------

    public function stats(): CrudStatistics
    {
        return new CrudStatistics($this->config);
    }

    public function purge(): CrudPurger
    {
        return new CrudPurger($this->config, $this->audit);
    }

    public function seeder(): CrudSeeder
    {
        return new CrudSeeder($this->config);
    }

    /**
     * Export en flux (CSV / JSON / NDJSON) des lignes de ce modèle.
     */
    public function exporter(): CrudExporter
    {
        return new CrudExporter($this);
    }

    /**
     * Import CSV (simulation, mode atomique, rapport d'erreurs par ligne). Les lignes sont
     * créées via ce service : hooks, audit et protection système s'appliquent. Utilisez
     * withoutRules()->importer() si un validateur externe (validateUsing) applique déjà les règles.
     */
    public function importer(): CrudImporter
    {
        return new CrudImporter($this);
    }

    // --- Lecture -------------------------------------------------------------------------------------

    /**
     * Requête brute du modèle, pour les besoins qui sortent du CRUD.
     */
    public function query(): QueryBuilder
    {
        return $this->config->newQuery();
    }

    public function find(int|string $id, bool $withTrashed = false): ?Model
    {
        $query = $this->config->newQuery();

        if ($withTrashed && $this->config->usesSoftDeletes()) {
            $query->withTrashed();
        }

        $found = $query->where($this->config->primaryKey(), '=', $id)->first();

        return $found instanceof Model ? $found : null;
    }

    public function findOrFail(int|string $id, bool $withTrashed = false): Model
    {
        return $this->find($id, $withTrashed) ?? throw CrudException::notFound($this->config->modelName(), $id);
    }

    /**
     * @param list<int|string> $ids
     * @return list<Model>
     */
    public function findMany(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        /** @var list<Model> $models */
        $models = $this->config->newQuery()->whereIn($this->config->primaryKey(), array_values($ids))->get();

        return $models;
    }

    /**
     * Premier enregistrement correspondant aux filtres (syntaxe de filtres de list()).
     *
     * @param array<string, mixed> $filters
     */
    public function firstWhere(array $filters): ?Model
    {
        $query = $this->config->newQuery();
        $this->applyFilters($query, $filters, true);
        $found = $query->first();

        return $found instanceof Model ? $found : null;
    }

    public function findBy(string $field, mixed $value): ?Model
    {
        return $this->firstWhere([$field => $value]);
    }

    public function exists(int|string $id): bool
    {
        return $this->config->newQuery()->where($this->config->primaryKey(), '=', $id)->exists();
    }

    /**
     * @param array<string, mixed> $filters
     */
    public function count(array $filters = []): int
    {
        $query = $this->config->newQuery();
        $this->applyFilters($query, $filters, $this->config->isStrict());

        return $query->count();
    }

    /**
     * Liste (sans pagination). Paramètres : search, search_mode, filters, sort,
     * scope (nom d'un scope déclaré), trashed ('with'|'only'), limit.
     *
     * @param array<string, mixed> $params
     * @return list<Model>
     */
    public function list(array $params = []): array
    {
        $query = $this->buildListQuery($params);

        if (isset($params['limit'])) {
            $query->limit(max(1, (int) $params['limit']));
        }

        /** @var list<Model> $models */
        $models = $query->get();

        return $models;
    }

    /**
     * Parcours en flux (une ligne à la fois, mémoire constante) : exports, traitements longs.
     * Mêmes paramètres que list() (search, filters, sort, scope, trashed, limit).
     * N'exécutez pas d'autre requête sur la même connexion pendant l'itération si votre
     * pilote travaille en mode non tamponné.
     *
     * @param array<string, mixed> $params
     * @return Generator<int, Model>
     */
    public function cursor(array $params = []): Generator
    {
        $query = $this->buildListQuery($params);

        if (isset($params['limit'])) {
            $query->limit(max(1, (int) $params['limit']));
        }

        foreach ($query->cursor() as $model) {
            if ($model instanceof Model) {
                yield $model;
            }
        }
    }

    /**
     * Comme cursor(), mais chaque élément est déjà un tableau « public » (champs exclus retirés).
     *
     * @param array<string, mixed> $params
     * @return Generator<int, array<string, mixed>>
     */
    public function cursorPresented(array $params = []): Generator
    {
        foreach ($this->cursor($params) as $model) {
            yield $this->config->present($model);
        }
    }

    /**
     * @param array<string, mixed> $params search, search_mode, filters, sort, scope, trashed, page, per_page
     */
    public function paginate(array $params = []): Paginator
    {
        $perPage = $this->config->clampPerPage(isset($params['per_page']) ? (int) $params['per_page'] : null);
        $page = max(1, (int) ($params['page'] ?? 1));

        return $this->buildListQuery($params)->paginate($page, $perPage);
    }

    /**
     * @param array<string, mixed> $params
     * @return list<array<string, mixed>>
     */
    public function listPresented(array $params = []): array
    {
        return $this->presentMany($this->list($params));
    }

    /**
     * Pagination dont les éléments sont déjà des tableaux « publics » (champs exclus retirés).
     *
     * @param array<string, mixed> $params
     */
    public function paginatePresented(array $params = []): Paginator
    {
        return $this->paginate($params)->map(fn (Model $model): array => $this->config->present($model));
    }

    /**
     * @return array<string, mixed>
     */
    public function present(Model $model): array
    {
        return $this->config->present($model);
    }

    /**
     * @param list<Model> $models
     * @return list<array<string, mixed>>
     */
    public function presentMany(array $models): array
    {
        return array_map(fn (Model $model): array => $this->config->present($model), $models);
    }

    /**
     * @return array<int|string, mixed>
     */
    public function pluck(string $column, ?string $key = null): array
    {
        foreach (array_filter([$column, $key]) as $field) {
            if (!$this->config->isFilterable($field)) {
                throw CrudException::invalidField($this->config->modelName(), $field, 'lecture non autorisée');
            }
        }

        return $this->config->newQuery()->pluck($column, $key);
    }

    // --- Écriture : opérations « modèle » ------------------------------------------------------------

    /**
     * @param array<string, mixed> $data
     */
    public function create(array $data): Model
    {
        $data = $this->config->applyDefaults($this->sanitize($data, true));
        $data = $this->runDataHooks('creating', $data, null);
        $this->assertRequired($data);

        if ($data === []) {
            throw CrudException::noData('create');
        }

        $this->assertValid($data, true, null);

        $class = $this->config->model();
        $model = $class::create($this->normalize($data));

        $this->runModelHooks('created', $model);

        return $model;
    }

    /**
     * Met à jour un enregistrement (hooks, règles de validation, protection système).
     *
     * $expectedVersion active le VERROU OPTIMISTE : valeur de updated_at lue par
     * l'appelant au moment d'afficher l'enregistrement. Si la ligne a changé depuis
     * (autre administrateur), une CrudException de nature « conflict » est levée et
     * rien n'est écrit. La comparaison est refaite dans la requête UPDATE elle-même
     * (WHERE updated_at = ?) : pas de fenêtre de course entre lecture et écriture.
     * Précision : updated_at a la seconde pour résolution ; deux modifications dans la
     * même seconde ne sont pas distinguées.
     *
     * @param array<string, mixed> $data
     */
    public function update(int|string $id, array $data, bool $withTrashed = false, ?string $expectedVersion = null): Model
    {
        $model = $this->findOrFail($id, $withTrashed);
        $this->assertNotSystem($model, 'modifier');
        $data = $this->sanitize($data, false);
        $data = $this->runDataHooks('updating', $data, $model);

        if ($data === []) {
            throw CrudException::noData('update');
        }

        $this->assertValid($data, false, $model->getKey());

        if ($expectedVersion === null) {
            $model->update($this->normalize($data));
        } else {
            $this->updateGuarded($model, $this->normalize($data), $withTrashed, $expectedVersion);
        }

        $this->runModelHooks('updated', $model);

        return $model;
    }

    /**
     * Met à jour l'enregistrement correspondant à $match, sinon le crée avec $match + $values.
     *
     * @param array<string, mixed> $match
     * @param array<string, mixed> $values
     */
    public function updateOrCreate(array $match, array $values = []): Model
    {
        $existing = $this->firstWhere($match);

        if ($existing === null) {
            return $this->create([...$match, ...$values]);
        }

        return $values === [] ? $existing : $this->update($existing->getKey(), $values);
    }

    /**
     * @param array<string, mixed> $match
     * @param array<string, mixed> $values
     */
    public function firstOrCreate(array $match, array $values = []): Model
    {
        return $this->firstWhere($match) ?? $this->create([...$match, ...$values]);
    }

    /**
     * Inverse un champ booléen (0/1) et retourne le modèle à jour.
     */
    public function toggle(int|string $id, string $field): Model
    {
        $model = $this->findOrFail($id);

        return $this->update($id, [$field => $model->getAttribute($field) ? 0 : 1]);
    }

    /**
     * Copie un enregistrement (clé, timestamps et champs exclus non copiés
     * sauf s'ils sont dans fillable()). $overrides permet de changer les
     * champs uniques (email, slug...).
     *
     * @param array<string, mixed> $overrides
     */
    public function duplicate(int|string $id, array $overrides = []): Model
    {
        $source = $this->findOrFail($id);
        $copy = [];

        foreach ($source->getAttributes() as $field => $value) {
            // Une copie n'est jamais un enregistrement système, même si l'original l'est.
            if ($field !== $this->config->systemColumn() && $this->config->isWritable((string) $field, true)) {
                $copy[$field] = $value;
            }
        }

        return $this->create([...$copy, ...$overrides]);
    }

    /**
     * Supprime (soft delete si le modèle l'active, sinon suppression réelle).
     */
    public function delete(int|string $id): bool
    {
        $model = $this->findOrFail($id);
        $this->assertNotSystem($model, 'supprimer');
        $this->runModelHooks('deleting', $model);
        $deleted = $model->delete();
        $this->runModelHooks('deleted', $model);

        return $deleted;
    }

    public function restore(int|string $id): Model
    {
        $this->assertSoftDeletes('restore');
        $model = $this->findOrFail($id, true);
        $this->runModelHooks('restoring', $model);
        $model->restore();
        $this->runModelHooks('restored', $model);

        return $model;
    }

    /**
     * Suppression réelle, même si le soft delete est activé.
     */
    public function forceDelete(int|string $id): bool
    {
        $model = $this->findOrFail($id, true);
        $this->assertNotSystem($model, 'supprimer');
        $this->audit?->markForce($model);
        $this->runModelHooks('deleting', $model);
        $deleted = $model->forceDelete();
        $this->runModelHooks('deleted', $model);

        return $deleted;
    }

    // --- Écriture : opérations en masse -------------------------------------------------------------------

    /**
     * Insertion multiple (defaults, champs autorisés, obligatoires et timestamps
     * appliqués). Les lignes sont regroupées par jeu de colonnes identique et
     * insérées par lots, de façon atomique. Pas de hooks par ligne.
     *
     * @param list<array<string, mixed>> $rows
     * @return int Nombre de lignes insérées.
     */
    public function createMany(array $rows): int
    {
        $groups = [];
        $now = $this->config->now();

        foreach ($rows as $row) {
            $row = $this->config->applyDefaults($this->sanitize($row, true));
            $this->assertRequired($row);

            if ($row === []) {
                continue;
            }

            if ($this->config->usesTimestamps()) {
                $row[$this->config->createdAtColumn()] ??= $now;
                $row[$this->config->updatedAtColumn()] ??= $now;
            }

            $row = $this->normalize($row);
            $columns = array_keys($row);
            sort($columns);
            $groups[implode('|', $columns)][] = $row;
        }

        if ($groups === []) {
            throw CrudException::noData('createMany');
        }

        return (int) $this->transaction(function () use ($groups): int {
            $inserted = 0;

            foreach ($groups as $group) {
                $size = max(1, intdiv(900, count($group[0])));

                foreach (array_chunk($group, $size) as $batch) {
                    $inserted += $this->config->newQuery()->insertMany($batch);
                }
            }

            return $inserted;
        });
    }

    /**
     * Met à jour toutes les lignes correspondant aux filtres (obligatoires).
     *
     * @param array<string, mixed> $filters
     * @param array<string, mixed> $data
     */
    public function updateWhere(array $filters, array $data): int
    {
        $this->assertFilters($filters, 'updateWhere');
        $data = $this->prepareBulkUpdate($data);
        $query = $this->config->newQuery();
        $this->applyFilters($query, $filters, true);
        $this->config->excludeSystem($query);
        $ids = $this->idsMatching($query);

        $affected = $query->update($data);
        $this->audit?->recordBulk('bulk_updated', $ids, ['bulk' => true, 'values' => $data]);

        return $affected;
    }

    /**
     * @param list<int|string> $ids
     * @param array<string, mixed> $data
     */
    public function updateMany(array $ids, array $data): int
    {
        if ($ids === []) {
            return 0;
        }

        $data = $this->prepareBulkUpdate($data);
        $ids = $this->actionableIds($ids, false);

        if ($ids === []) {
            return 0;
        }

        $affected = $this->config->newQuery()->whereIn($this->config->primaryKey(), $ids)->update($data);
        $this->audit?->recordBulk('bulk_updated', $ids, ['bulk' => true, 'values' => $data]);

        return $affected;
    }

    /**
     * Met à jour TOUTES les lignes. Nécessite $confirm = true.
     *
     * @param array<string, mixed> $data
     */
    public function updateAll(array $data, bool $confirm = false): int
    {
        if (!$confirm) {
            throw CrudException::unsafe('updateAll() modifierait toutes les lignes de ' . $this->config->table() . '.');
        }

        $data = $this->prepareBulkUpdate($data);

        if (!$this->config->hasSystem() && $this->audit === null) {
            return $this->config->newQuery()->updateAll($data, true);
        }

        // Avec des enregistrements système (ou un audit), on passe par une requête filtrée.
        $query = $this->config->newQuery();
        $this->config->excludeSystem($query);
        $ids = $this->idsMatching($query);

        $affected = $this->config->hasSystem()
            ? $query->update($data)
            : $query->updateAll($data, true);
        $this->audit?->recordBulk('bulk_updated', $ids, ['bulk' => true, 'values' => $data]);

        return $affected;
    }

    /**
     * @param list<int|string> $ids
     */
    public function deleteMany(array $ids): int
    {
        if ($ids === []) {
            return 0;
        }

        $ids = $this->actionableIds($ids, false);

        if ($ids === []) {
            return 0;
        }

        $query = $this->config->newQuery()->whereIn($this->config->primaryKey(), $ids);
        $this->excludeAlreadyTrashed($query);

        $affected = $query->delete();
        $this->audit?->recordBulk('bulk_deleted', $ids);

        return $affected;
    }

    /**
     * @param array<string, mixed> $filters
     */
    public function deleteWhere(array $filters): int
    {
        $this->assertFilters($filters, 'deleteWhere');
        $query = $this->config->newQuery();
        $this->applyFilters($query, $filters, true);
        $this->excludeAlreadyTrashed($query);
        $this->config->excludeSystem($query);
        $ids = $this->idsMatching($query);

        $affected = $query->delete();
        $this->audit?->recordBulk('bulk_deleted', $ids);

        return $affected;
    }

    /**
     * @param list<int|string> $ids
     */
    public function restoreMany(array $ids): int
    {
        $this->assertSoftDeletes('restoreMany');

        if ($ids === []) {
            return 0;
        }

        $ids = $this->actionableIds($ids, true);

        if ($ids === []) {
            return 0;
        }

        $affected = $this->config->newQuery()
            ->withTrashed()
            ->whereIn($this->config->primaryKey(), $ids)
            ->restore();
        $this->audit?->recordBulk('bulk_restored', $ids);

        return $affected;
    }

    /**
     * @param list<int|string> $ids
     */
    public function forceDeleteMany(array $ids): int
    {
        if ($ids === []) {
            return 0;
        }

        $ids = $this->actionableIds($ids, true);

        if ($ids === []) {
            return 0;
        }

        $query = $this->config->newQuery();

        if ($this->config->usesSoftDeletes()) {
            $query->withTrashed();
        }

        $affected = $query->whereIn($this->config->primaryKey(), $ids)->forceDelete();
        $this->audit?->recordBulk('bulk_force_deleted', $ids);

        return $affected;
    }

    public function increment(int|string $id, string $field, int $amount = 1): int
    {
        return $this->step($id, $field, $amount, true);
    }

    public function decrement(int|string $id, string $field, int $amount = 1): int
    {
        return $this->step($id, $field, $amount, false);
    }

    /** Exécute le callback dans une transaction ou un savepoint imbriqué sûr. */
    public function transaction(Closure $callback): mixed
    {
        $connection = $this->config->connection();

        return $connection->transaction(fn (): mixed => $callback($this));
    }

    // --- Construction de requêtes ----------------------------------------------------------------------------

    /**
     * @param array<string, mixed> $params
     */
    private function buildListQuery(array $params): QueryBuilder
    {
        $query = $this->config->newQuery();
        $strict = $this->config->isStrict();

        $trashed = $params['trashed'] ?? null;

        if ($trashed !== null) {
            if (!$this->config->usesSoftDeletes()) {
                if ($strict) {
                    throw CrudException::notSupported($this->config->modelName() . " n'utilise pas le soft delete.");
                }
            } elseif ($trashed === 'with') {
                $query->withTrashed();
            } elseif ($trashed === 'only') {
                $query->onlyTrashed();
            }
        }

        $scope = $params['scope'] ?? null;

        if (is_string($scope) && $scope !== '' && !$this->config->applyScope($query, $scope) && $strict) {
            throw CrudException::notSupported("Scope inconnu : {$scope}.");
        }

        $term = isset($params['search']) ? trim((string) $params['search']) : '';

        if ($term !== '') {
            $columns = array_values(array_filter(
                $this->config->getSearchable(),
                fn (string $field): bool => $this->config->isSearchable($field)
            ));

            if ($columns === []) {
                if ($strict) {
                    throw CrudException::notSupported('Recherche impossible : appelez searchable([...]) pour déclarer les champs.');
                }
            } else {
                $query->search($columns, $term, (string) ($params['search_mode'] ?? 'contains'));
            }
        }

        $this->applyFilters($query, (array) ($params['filters'] ?? []), $strict);

        $sort = $this->config->parseSort($params['sort'] ?? null);

        foreach ($sort as [$field, $direction]) {
            $query->orderBy($field, $direction);
        }

        // Ordre stable : indispensable pour une pagination cohérente.
        if ($sort === []) {
            $query->orderBy($this->config->primaryKey(), 'ASC');
        }

        return $query;
    }

    /**
     * Filtres : champ => valeur (=), champ => [liste] (IN), ou champ => [opérateur => valeur]
     * avec eq, ne, gt, gte, lt, lte, like, not_like, in, not_in, between, null.
     *
     *   ['status' => 'active', 'role' => ['admin', 'editor'], 'age' => ['gte' => 18, 'lt' => 65],
     *    'deleted_by' => ['null' => true]]
     *
     * @param array<string, mixed> $filters
     */
    private function applyFilters(QueryBuilder $query, array $filters, bool $strict): void
    {
        foreach ($filters as $field => $spec) {
            $field = (string) $field;

            if (!$this->config->isFilterable($field)) {
                if ($strict) {
                    throw CrudException::invalidField($this->config->modelName(), $field, 'filtre non autorisé');
                }

                continue;
            }

            if (!is_array($spec)) {
                $this->applyOperator($query, $field, 'eq', $spec, $strict);

                continue;
            }

            if (array_is_list($spec)) {
                $this->applyOperator($query, $field, 'in', $spec, $strict);

                continue;
            }

            foreach ($spec as $operator => $value) {
                $this->applyOperator($query, $field, strtolower((string) $operator), $value, $strict);
            }
        }
    }

    private function applyOperator(QueryBuilder $query, string $field, string $operator, mixed $value, bool $strict): void
    {
        $value = is_bool($value) ? (int) $value : $value;

        switch ($operator) {
            case 'eq':
                $value === null ? $query->whereNull($field) : $query->where($field, '=', $value);
                break;
            case 'ne':
                $value === null ? $query->whereNotNull($field) : $query->where($field, '<>', $value);
                break;
            case 'gt':
            case 'gte':
            case 'lt':
            case 'lte':
            case 'like':
            case 'not_like':
                $query->where($field, self::COMPARISONS[$operator], $value);
                break;
            case 'in':
                $values = array_values((array) $value);
                $values === [] ? $query->whereRaw('1 = 0') : $query->whereIn($field, $values);
                break;
            case 'not_in':
                $values = array_values((array) $value);

                if ($values !== []) {
                    $query->whereNotIn($field, $values);
                }
                break;
            case 'between':
                $range = array_values((array) $value);

                if (count($range) !== 2) {
                    throw CrudException::invalidField($this->config->modelName(), $field, 'between attend [min, max]');
                }

                $query->whereBetween($field, $range);
                break;
            case 'null':
                filter_var($value, FILTER_VALIDATE_BOOLEAN) ? $query->whereNull($field) : $query->whereNotNull($field);
                break;
            default:
                if ($strict) {
                    throw CrudException::invalidOperator($operator);
                }
        }
    }

    // --- Interne --------------------------------------------------------------------------------------------------

    /**
     * @param array<string, mixed> $data
     */
    private function assertValid(array $data, bool $creating, int|string|null $ignoreId): void
    {
        if (!$this->validate || $this->config->getRules() === []) {
            return;
        }

        $errors = $this->validate($data, $creating, $ignoreId);

        if ($errors !== []) {
            throw CrudException::validation($this->config->modelName(), $errors);
        }
    }

    private function assertNotSystem(Model $model, string $action): void
    {
        if ($this->config->isSystem($model)) {
            throw CrudException::systemRecord($this->config->modelName(), $action);
        }
    }

    /**
     * UPDATE conditionnel pour le verrou optimiste, puis synchronisation du modèle.
     *
     * @param array<string, mixed> $data
     */
    private function updateGuarded(Model $model, array $data, bool $withTrashed, string $expected): void
    {
        if (!$this->config->usesTimestamps()) {
            throw CrudException::notSupported(
                'Verrou optimiste impossible : ' . $this->config->modelName() . " n'a pas de colonne updated_at."
            );
        }

        $column = $this->config->updatedAtColumn();

        // Échec rapide : la version lue à l'instant diffère déjà de celle attendue.
        if ((string) $model->getAttribute($column) !== $expected) {
            throw CrudException::conflict($this->config->modelName(), $model->getKey());
        }

        $data[$column] = $this->config->now();
        $query = $this->config->newQuery();

        if ($withTrashed && $this->config->usesSoftDeletes()) {
            $query->withTrashed();
        }

        $affected = $query
            ->where($this->config->primaryKey(), '=', $model->getKey())
            ->where($column, '=', $expected)
            ->update($data);

        if ($affected === 0) {
            // MySQL ne compte pas une ligne identique comme « affectée » : on revérifie la version.
            $current = $this->find($model->getKey(), $withTrashed);

            if ($current === null || (string) $current->getAttribute($column) !== $expected) {
                throw CrudException::conflict($this->config->modelName(), $model->getKey());
            }
        }

        foreach ($data as $name => $value) {
            $model->setAttribute((string) $name, $value);
        }
    }

    /**
     * Identifiants réellement traitables par une opération en masse : existants (corbeille
     * comprise si $withTrashed) et NON système. N'interroge la base que si nécessaire
     * (présence de la colonne système ou audit actif).
     *
     * @param list<int|string> $ids
     * @return list<int|string>
     */
    private function actionableIds(array $ids, bool $withTrashed): array
    {
        $ids = array_values($ids);

        if (!$this->config->hasSystem() && $this->audit === null) {
            return $ids;
        }

        $query = $this->config->newQuery();

        if ($withTrashed && $this->config->usesSoftDeletes()) {
            $query->withTrashed();
        }

        $query->whereIn($this->config->primaryKey(), $ids);
        $this->config->excludeSystem($query);

        /** @var list<int|string> $found */
        $found = $query->select($this->config->primaryKey())->get();

        return array_values($found);
    }

    /**
     * Clés des lignes visées par $query (pour l'audit). Vide si l'audit est inactif.
     *
     * @return list<int|string>
     */
    private function idsMatching(QueryBuilder $query): array
    {
        if ($this->audit === null) {
            return [];
        }

        /** @var list<int|string> $ids */
        $ids = (clone $query)->select($this->config->primaryKey())->get();

        return array_values($ids);
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function sanitize(array $data, bool $creating): array
    {
        [$accepted, $rejected] = $this->config->splitWritable($data, $creating);

        if ($rejected !== [] && $this->config->isStrict()) {
            throw CrudException::forbiddenFields($this->config->modelName(), $rejected);
        }

        return $accepted;
    }

    /**
     * bool -> 0/1 (un false PDO deviendrait '' sinon), array -> JSON.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function normalize(array $data): array
    {
        foreach ($data as $field => $value) {
            $data[$field] = match (true) {
                is_bool($value) => (int) $value,
                is_array($value) => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                default => $value,
            };
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function prepareBulkUpdate(array $data): array
    {
        $data = $this->sanitize($data, false);

        if ($data === []) {
            throw CrudException::noData('mise à jour en masse');
        }

        if ($this->config->usesTimestamps()) {
            $data[$this->config->updatedAtColumn()] ??= $this->config->now();
        }

        return $this->normalize($data);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function assertRequired(array $data): void
    {
        $missing = $this->config->missingRequired($data);

        if ($missing !== []) {
            throw CrudException::missingRequired($this->config->modelName(), $missing);
        }
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function assertFilters(array $filters, string $operation): void
    {
        if ($filters === []) {
            throw CrudException::unsafe("{$operation}() sans filtre toucherait toute la table.");
        }
    }

    private function assertSoftDeletes(string $operation): void
    {
        if (!$this->config->usesSoftDeletes()) {
            throw CrudException::notSupported(
                "{$operation}() nécessite le soft delete ({$this->config->modelName()} ne l'active pas)."
            );
        }
    }

    /**
     * Évite de ré-horodater deleted_at sur des lignes déjà dans la corbeille.
     */
    private function excludeAlreadyTrashed(QueryBuilder $query): void
    {
        if ($this->config->usesSoftDeletes()) {
            $query->whereNull($this->config->deletedAtColumn());
        }
    }

    private function step(int|string $id, string $field, int $amount, bool $up): int
    {
        if (!$this->config->isWritable($field, false)) {
            throw CrudException::invalidField($this->config->modelName(), $field, 'champ non modifiable');
        }

        if ($this->config->hasSystem()) {
            $current = $this->find($id);

            if ($current !== null) {
                $this->assertNotSystem($current, 'modifier');
            }
        }

        $extra = $this->config->usesTimestamps() ? [$this->config->updatedAtColumn() => $this->config->now()] : [];
        $query = $this->config->newQuery()->where($this->config->primaryKey(), '=', $id);

        $affected = $up ? $query->increment($field, $amount, $extra) : $query->decrement($field, $amount, $extra);

        if ($affected > 0) {
            $this->audit?->recordBulk('adjusted', [$id], ['field' => $field, 'delta' => $up ? $amount : -$amount]);
        }

        return $affected;
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function runDataHooks(string $event, array $data, ?Model $model): array
    {
        foreach ($this->hooks[$event] ?? [] as $hook) {
            $result = $hook($data, $model);

            if ($result === false) {
                throw CrudException::cancelled($this->config->modelName(), $event);
            }

            if (is_array($result)) {
                $data = $result;
            }
        }

        return $data;
    }

    private function runModelHooks(string $event, Model $model): void
    {
        foreach ($this->hooks[$event] ?? [] as $hook) {
            $result = $hook($model);

            if ($result === false && in_array($event, ['deleting', 'restoring'], true)) {
                throw CrudException::cancelled($this->config->modelName(), $event);
            }
        }
    }
}
