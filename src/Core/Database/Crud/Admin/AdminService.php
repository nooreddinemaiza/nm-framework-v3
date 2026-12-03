<?php

declare(strict_types=1);

namespace Core\Database\Crud\Admin;

use Closure;
use Core\Database\Crud\Crud;
use Core\Database\Crud\CrudAudit;
use Core\Database\Crud\CrudConfig;
use Core\Database\Crud\CrudException;
use Core\Database\Crud\CrudExporter;
use Core\Database\Crud\CrudRules;
use Core\Database\Crud\CrudService;
use Core\Database\Model;
use Core\Database\Paginator;
use RuntimeException;
use WeakMap;

/**
 * Service du panneau d'administration : indépendant du routeur, des requêtes
 * et du moteur de vues. Il reçoit des tableaux, retourne des tableaux
 * (sérialisables en JSON) ou lève une AdminException (statut HTTP + erreurs).
 *
 *   $admin = new AdminService(fn (string $permission): bool => $currentUser->can($permission));
 *   $admin->list('users', ['page' => 2, 'search' => 'ali', 'scope' => 'actifs', 'filters' => ['age' => ['gte' => 18]]]);
 *   $admin->save('users', ['name' => 'Ali', 'email' => 'ali@example.com', '_version' => $row['_version']], $id);
 *
 * Chaque action vérifie : ressource connue -> action activée (sinon 404) ->
 * permission « {slug}.{action} » accordée (sinon 403).
 *
 * Ce que le panneau expose en plus du CRUD de base :
 *  - règles déclaratives des champs (AdminField::rules()/unique()) : erreurs précises par champ ;
 *  - verrou optimiste : chaque ligne porte « _version » (updated_at) à renvoyer à save() ;
 *    un conflit répond 409 avec la version courante ;
 *  - enregistrements système (colonne is_system) : « _system » = true, modification et
 *    suppression refusées (403), ignorés par les actions groupées ;
 *  - duplicate(), toggle(), adjust(), bulkUpdate() ;
 *  - filtres avancés (gt, lt, between, in, null...) et scopes nommés (onglets) ;
 *  - relations : libellés dans les lignes (« _labels ») et recherche à distance (relationOptions()) ;
 *  - export() en flux et import() CSV avec simulation et rapport par ligne ;
 *  - history() : journal d'audit d'un enregistrement (ressource déclarée avec audit()).
 */
final class AdminService
{
    private const MAX_BULK = 500;

    private const MAX_FILTERS = 20;

    private const MAX_FILTER_VALUES = 50;

    private const MAX_IMPORT_BYTES = 5 * 1024 * 1024;

    private const BULK_ACTIONS = ['delete' => 'delete', 'restore' => 'restore', 'force_delete' => 'forceDelete'];

    private const FILTER_OPERATORS = ['eq', 'ne', 'gt', 'gte', 'lt', 'lte', 'like', 'not_like', 'in', 'not_in', 'between', 'null'];

    /** Opérateurs proposés par l'interface selon le type du champ. */
    private const OPERATORS_BY_TYPE = [
        'text'     => ['like', 'eq', 'ne', 'null'],
        'number'   => ['eq', 'ne', 'gt', 'gte', 'lt', 'lte', 'between', 'null'],
        'boolean'  => ['eq'],
        'select'   => ['eq', 'ne', 'in', 'null'],
        'date'     => ['eq', 'gte', 'lte', 'between', 'null'],
        'relation' => ['eq', 'in', 'null'],
    ];

    /** Types de champ sur lesquels la détection de doublons est proposée. */
    private const DUPLICABLE_TYPES = ['text', 'email', 'number', 'select', 'relation'];

    private const TRUE_WORDS = ['1', 'true', 'yes', 'on', 'oui', 'vrai', 'actif', 'x'];

    private const FALSE_WORDS = ['0', 'false', 'no', 'off', 'non', 'faux', 'inactif'];

    /** @var WeakMap<CrudService, array<string, true>>|null Ressources déjà configurées, par service CRUD. */
    private static ?WeakMap $booted = null;
    private const MAX_REPLACE = 2000;
    private const MAX_MERGE = 20;
    /**
     * @param Closure(string): bool $can Retourne true si l'utilisateur courant possède la permission.
     */
    public function __construct(private readonly Closure $can) {}

    // --- Découverte -----------------------------------------------------------------------------------
    /**
     * Ressources dont l'utilisateur peut consulter la liste (navigation).
     *
     * @return list<array{slug: string, label: string, singular: string}>
     */
    public function resources(): array
    {
        $visible = [];

        foreach (AdminRegistry::all() as $resource) {
            if ($this->allowed($resource, 'list')) {
                $visible[] = [
                    'slug'     => $resource->slug(),
                    'label'    => $resource->plural(),
                    'singular' => $resource->singular(),
                ];
            }
        }

        return $visible;
    }
    /**
     * Fusionne des doublons dans un enregistrement cible : les champs VIDES de la cible sont
     * complétés avec la première valeur renseignée des sources (dans l'ordre fourni), puis les
     * sources sont supprimées (corbeille si le modèle utilise le soft delete).
     * Les données liées dans d'autres tables sont rattachées par AdminResource::mergeUsing().
     * Les champs uniques, mots de passe, booléens, JSON et « à la création seulement » ne sont
     * jamais copiés. Simulation par défaut. Enregistrements système refusés (403).
     *
     * @param list<mixed> $sourceIds
     * @return array{message: string, dry_run: bool, filled: list<string>, merged: int, data: array<string, mixed>|null}
     */
    public function merge(string $slug, mixed $targetId, array $sourceIds, bool $dryRun = true): array
    {
        $resource = $this->resource($slug, 'merge');
        $crud = $this->crud($resource);
        $target = $this->key($targetId);
        $sources = array_values(array_filter($this->keys($sourceIds), static fn(int|string $id): bool => $id !== $target));

        if ($sources === []) {
            throw AdminException::badRequest('Choisissez au moins un enregistrement à fusionner dans la cible.');
        }

        if (count($sources) > self::MAX_MERGE) {
            throw AdminException::badRequest('Fusion limitée à ' . self::MAX_MERGE . ' enregistrements à la fois.');
        }

        $model = $crud->find($target) ?? throw AdminException::notFound($resource->singular());
        $this->assertEditable($crud, $model);
        $others = [];

        foreach ($sources as $id) {
            $other = $crud->find($id) ?? throw AdminException::notFound($resource->singular());
            $this->assertEditable($crud, $other);
            $others[] = $other;
        }

        $entered = [];
        $filled = [];

        foreach ($resource->getFields() as $field) {
            if (
                $field->isPassword() || $field->isOnlyOnCreate() || $field->hasRule('unique')
                || in_array($field->type(), ['boolean', 'json'], true)
            ) {
                continue;
            }

            $current = $model->getAttribute($field->name());

            if ($current !== null && trim((string) $current) !== '') {
                continue;
            }

            foreach ($others as $other) {
                $value = $other->getAttribute($field->name());

                if ($value !== null && trim((string) $value) !== '') {
                    $entered[$field->name()] = $value;
                    $filled[] = $field->label();

                    break;
                }
            }
        }

        $payload = [];

        if ($entered !== []) {
            [$payload, $errors] = $this->buildPayload($resource, $crud, $entered, false, $target);

            if ($errors !== []) {
                throw AdminException::validation($errors);
            }
        }

        $count = count($sources);

        if ($dryRun) {
            return [
                'message' => "Simulation : {$count} enregistrement(s) seraient fusionnés dans « " . $resource->singular() . " {$target} »"
                    . ($filled === [] ? '.' : ', champs complétés : ' . implode(', ', $filled) . '.'),
                'dry_run' => true,
                'filled' => $filled,
                'merged' => 0,
                'data' => null,
            ];
        }

        $writer = $crud->withoutRules();
        $callback = $resource->mergeCallback();

        $this->guard(static function () use ($crud, $writer, $callback, $payload, $target, $model, $others, $sources): void {
            $crud->transaction(static function () use ($crud, $writer, $callback, $payload, $target, $model, $others, $sources): void {
                if ($payload !== []) {
                    $writer->update($target, $payload);
                }

                if ($callback !== null) {
                    $callback($crud, $model, $others);
                }

                $crud->deleteMany($sources);
            });
        }, 'Fusion impossible.');

        $fresh = $crud->find($target) ?? $model;

        return [
            'message' => "{$count} enregistrement(s) fusionné(s).",
            'dry_run' => false,
            'filled' => $filled,
            'merged' => $count,
            'data' => $this->rowFor($crud, $resource, $fresh),
        ];
    }
    /**
     * Annule une entrée du journal d'audit :
     *  - « updated »  : remet les champs à leur ancienne valeur (champs masqués, mots de passe,
     *                   « à la création seulement » et valeurs tronquées par le journal : refusés) ;
     *  - « deleted »  : restaure l'enregistrement de la corbeille (exige aussi la permission restore).
     * L'opération est elle-même journalisée (nouvelle entrée « updated » / « restored »).
     * Paramètre dry_run : aperçu sans écriture (faux par défaut).
     *
     * @return array{message: string, dry_run: bool, changes: list<array<string, mixed>>, data: array<string, mixed>|null}
     */
    public function revert(string $slug, mixed $id, mixed $entryId, bool $dryRun = false): array
    {
        $resource = $this->resource($slug, 'revert');
        $crud = $this->crud($resource);
        $auditor = $crud->auditor() ?? throw AdminException::notFound('Historique');
        $key = $this->key($id);
        $entry = $auditor->entry($key, $this->key($entryId)) ?? throw AdminException::notFound('Entrée d\'historique');
        $action = (string) $entry['action'];

        if ($action === 'deleted') {
            $this->authorize($resource, 'restore');
            $model = $crud->find($key, true) ?? throw AdminException::notFound($resource->singular());

            if (!$model->isTrashed()) {
                throw AdminException::badRequest('Cet enregistrement n\'est plus dans la corbeille.');
            }

            if ($dryRun) {
                return ['message' => 'Simulation : l\'enregistrement serait restauré.', 'dry_run' => true, 'changes' => [], 'data' => null];
            }

            $restored = $this->guard(fn() => $crud->restore($key), 'Restauration impossible.');

            return ['message' => 'Restauré.', 'dry_run' => false, 'changes' => [], 'data' => $this->rowFor($crud, $resource, $restored)];
        }

        if ($action !== 'updated') {
            throw AdminException::badRequest('Cette entrée ne peut pas être annulée.');
        }

        $model = $crud->find($key) ?? throw AdminException::notFound($resource->singular());
        $this->assertEditable($crud, $model);
        $target = [];
        $changes = [];

        foreach ((array) ($entry['data']['fields'] ?? []) as $name => $change) {
            $field = $resource->field((string) $name);

            if ($field === null || $field->isPassword() || $field->isOnlyOnCreate()) {
                continue;
            }

            $from = is_array($change) ? ($change['from'] ?? null) : null;

            if ($from === CrudAudit::MASK) {
                continue;
            }

            if (is_string($from) && mb_strlen($from) > 1000) {
                throw AdminException::badRequest('Valeur tronquée dans le journal : retour impossible pour « ' . $field->label() . ' ».');
            }

            $target[(string) $name] = $from;
            $changes[] = ['field' => (string) $name, 'label' => $field->label(), 'current' => $model->getAttribute((string) $name), 'restored' => $from];
        }

        if ($target === []) {
            throw AdminException::badRequest('Aucun champ restaurable dans cette entrée.');
        }

        [$payload, $errors] = $this->buildPayload($resource, $crud, $target, false, $key);

        if ($errors !== []) {
            throw AdminException::validation($errors, 'Retour arrière impossible : les anciennes valeurs ne sont plus valides.');
        }

        if ($dryRun) {
            return ['message' => count($changes) . ' champ(s) seraient restaurés.', 'dry_run' => true, 'changes' => $changes, 'data' => null];
        }

        $updated = $this->guard(fn() => $crud->withoutRules()->update($key, $payload), 'Retour arrière impossible.');

        return ['message' => count($changes) . ' champ(s) restauré(s).', 'dry_run' => false, 'changes' => $changes, 'data' => $this->rowFor($crud, $resource, $updated)];
    }
    /**
     * Description complète d'une ressource pour la page : champs, colonnes, filtres,
     * scopes (onglets), permissions, options d'export / import.
     *
     * Le choix des colonnes affichées est mémorisé côté client : « column_storage_key »
     * est la clé à utiliser (localStorage) pour cette ressource.
     *
     * @return array<string, mixed>
     */
    public function meta(string $slug): array
    {
        $resource = $this->resource($slug, 'list');
        $config = $this->crud($resource)->config();
        $primaryKey = $config->primaryKey();

        $columns = [['key' => $primaryKey, 'label' => 'ID', 'type' => 'number', 'default_visible' => true]];

        foreach ($resource->getFields() as $field) {
            if ($field->isListed()) {
                $columns[] = ['key' => $field->name(), 'label' => $field->label(), 'type' => $field->type(), 'default_visible' => true];
            }
        }

        if ($config->usesTimestamps()) {
            $columns[] = ['key' => $config->createdAtColumn(), 'label' => 'Créé le', 'type' => 'datetime', 'default_visible' => true];
        }

        $abilities = [];

        foreach (AdminResource::ACTIONS as $action) {
            $abilities[$action] = $this->allowed($resource, $action);
        }

        $scopes = [];

        foreach ($config->getScopes() as $name => $scope) {
            $scopes[] = ['name' => $name, 'label' => $scope['label']];
        }

        $importable = [];

        foreach ($resource->getFields() as $field) {
            $importable[] = ['name' => $field->name(), 'label' => $field->label(), 'required' => $field->isRequired() && $field->type() !== 'boolean'];
        }

        return [
            'slug'               => $resource->slug(),
            'label'              => $resource->plural(),
            'singular'           => $resource->singular(),
            'primary_key'        => $primaryKey,
            'title_field'        => $resource->getTitleField($primaryKey),
            'soft_deletes'       => $config->usesSoftDeletes(),
            'has_system'         => $config->hasSystem(),
            'audited'            => $abilities['history'],
            'optimistic_lock'    => $this->locks($resource, $config),
            'version_key'        => '_version',
            'column_storage_key' => 'admin.columns.' . $resource->slug(),
            'columns'            => $columns,
            'fields'             => array_map(static fn(AdminField $field): array => $field->toArray(), $resource->getFields()),
            'filters'            => $this->filterDescriptors($resource, $config),
            'scopes'             => $scopes,
            'abilities'          => $abilities,
            'seed_limit'         => $resource->getSeedLimit(),
            'export'             => ['formats' => CrudExporter::FORMATS, 'limit' => $resource->getExportLimit()],
            'import'             => ['limit' => $resource->getImportLimit(), 'columns' => $importable],
            'stats'              => [
                'groupable'  => $this->statDescriptors($resource, ['select', 'boolean', 'relation']),
                'numeric'    => $this->statDescriptors($resource, ['number', 'decimal']),
                'duplicable' => $this->statDescriptors($resource, self::DUPLICABLE_TYPES),
                'can_trashed' => $config->usesSoftDeletes() && $this->canSeeTrashed($resource),
                'timestamps' => $config->usesTimestamps(),
            ],
        ];
    }

    // --- Lecture ---------------------------------------------------------------------------------------------

    /**
     * Liste paginée. Paramètres : page, per_page, search, sort (« -created_at »),
     * trashed (« with »|« only »), scope (nom d'un scope), filters.
     *
     * Filtres : champ => valeur (égalité), champ => [a, b] (IN), ou
     * champ => [opérateur => valeur] avec eq, ne, gt, gte, lt, lte, like, not_like,
     * in, not_in, between, null (seuls les champs listés et la clé primaire sont filtrables).
     *
     * @param array<string, mixed> $query
     * @return array{data: list<array<string, mixed>>, meta: array<string, int|null>}
     */
    public function list(string $slug, array $query): array
    {
        $resource = $this->resource($slug, 'list');
        $crud = $this->crud($resource);
        $page = $this->guard(fn() => $crud->paginate($this->listParams($resource, $crud, $query)), 'Liste indisponible.');

        $models = [];

        foreach ($page->items() as $model) {
            if ($model instanceof Model) {
                $models[] = $model;
            }
        }

        $labels = $this->relationLabels($resource, $models);
        $rows = [];

        foreach ($models as $model) {
            $rows[] = $this->row($crud, $resource, $model, $labels);
        }

        return ['data' => $rows, 'meta' => $this->pageMeta($page)];
    }

    /**
     * @return array{data: array<string, mixed>}
     */
    public function show(string $slug, mixed $id): array
    {
        $resource = $this->resource($slug, 'show');
        $crud = $this->crud($resource);
        $model = $crud->find($this->key($id), $this->canSeeTrashed($resource));

        if ($model === null) {
            throw AdminException::notFound($resource->singular());
        }

        return ['data' => $this->row($crud, $resource, $model, $this->relationLabels($resource, [$model]))];
    }

    /**
     * Choix d'un champ relation, pour la recherche à distance du formulaire.
     *
     * @return array{data: list<array{value: string, label: string}>}
     */
    public function relationOptions(string $slug, string $field, string $search = ''): array
    {
        $resource = $this->resource($slug, 'list');
        $definition = $resource->field($field);

        if ($definition === null || !$definition->isRelation()) {
            throw AdminException::notFound('Champ');
        }

        $options = $this->guard(
            static fn(): array => $definition->relationOptions(mb_substr(trim($search), 0, 100), 20),
            'Recherche indisponible.'
        );

        return ['data' => $options];
    }

    /**
     * Historique d'un enregistrement (du plus récent au plus ancien). Paramètres : page, per_page.
     * Disponible pour les ressources déclarées avec AdminResource::audit(). Fonctionne aussi
     * pour un enregistrement supprimé définitivement (l'historique subsiste).
     *
     * @param array<string, mixed> $query
     * @return array{data: list<array<string, mixed>>, meta: array<string, int|null>, labels: array<string, string>}
     */
    public function history(string $slug, mixed $id, array $query = []): array
    {
        $resource = $this->resource($slug, 'history');
        $crud = $this->crud($resource);
        $auditor = $crud->auditor() ?? throw AdminException::notFound('Historique');
        $key = $this->key($id);

        $page = $this->guard(
            static fn(): Paginator => $auditor->history($key, max(1, (int) ($query['page'] ?? 1)), (int) ($query['per_page'] ?? 20)),
            'Historique indisponible.'
        );

        $labels = [$crud->config()->primaryKey() => 'ID'];

        foreach ($resource->getFields() as $field) {
            $labels[$field->name()] = $field->label();
        }

        return [
            'data'   => array_values((array) $page->items()),
            'meta'   => $this->pageMeta($page),
            'labels' => $labels,
        ];
    }

    // --- Écriture ----------------------------------------------------------------------------------------------

    /**
     * Crée (sans $id) ou met à jour (avec $id) un enregistrement.
     *
     * Validation : AdminField (type, longueur, relation) puis règles déclaratives
     * (unique, min, max, in, regex...) sur les valeurs SAISIES ; casting / hash ensuite.
     * Mise à jour : « _version » (valeur de la ligne lue) active le verrou optimiste ;
     * obligatoire quand la ressource le verrouille (voir AdminResource::optimisticLock()).
     *
     * @param array<string, mixed> $data
     * @return array{message: string, data: array<string, mixed>}
     */
    public function save(string $slug, array $data, mixed $id = null): array
    {
        $creating = $id === null || $id === '';
        $resource = $this->resource($slug, $creating ? 'create' : 'update');
        $crud = $this->crud($resource);
        $key = $creating ? null : $this->key($id);

        [$payload, $errors] = $this->buildPayload($resource, $crud, $data, $creating, $key);

        if ($errors !== []) {
            throw AdminException::validation($errors);
        }

        // Les règles ont déjà été appliquées sur les valeurs saisies : pas de seconde validation.
        $writer = $crud->withoutRules();

        if ($creating) {
            $model = $this->guard(fn() => $writer->create($payload), 'Création impossible : une valeur est déjà utilisée ou invalide.');

            return ['message' => $resource->singular() . ' créé.', 'data' => $this->rowFor($crud, $resource, $model)];
        }

        assert($key !== null);
        $model = $crud->find($key);

        if ($model === null) {
            throw AdminException::notFound($resource->singular());
        }

        $this->assertEditable($crud, $model);

        if ($payload === []) {
            throw AdminException::badRequest('Aucune modification à enregistrer.');
        }

        $version = $this->requestedVersion($resource, $crud->config(), $data);

        try {
            $model = $this->guard(
                fn() => $writer->update($key, $payload, false, $version),
                'Mise à jour impossible : une valeur est déjà utilisée ou invalide.'
            );
        } catch (AdminException $e) {
            if ($e->status === 409) {
                throw AdminException::conflict(current: $this->currentSnapshot($crud, $resource, $key));
            }

            throw $e;
        }

        return ['message' => $resource->singular() . ' mis à jour.', 'data' => $this->rowFor($crud, $resource, $model)];
    }

    /**
     * @return array{message: string}
     */
    public function delete(string $slug, mixed $id): array
    {
        $resource = $this->resource($slug, 'delete');
        $crud = $this->crud($resource);
        $key = $this->key($id);
        $model = $crud->find($key);

        if ($model === null) {
            throw AdminException::notFound($resource->singular());
        }

        $this->assertEditable($crud, $model);
        $this->guard(fn() => $crud->delete($key), 'Suppression impossible.');

        return ['message' => $crud->config()->usesSoftDeletes() ? 'Placé dans la corbeille.' : 'Supprimé.'];
    }

    /**
     * @return array{message: string}
     */
    public function restore(string $slug, mixed $id): array
    {
        $resource = $this->resource($slug, 'restore');
        $crud = $this->crud($resource);
        $key = $this->key($id);

        if ($crud->find($key, true) === null) {
            throw AdminException::notFound($resource->singular());
        }

        $this->guard(fn() => $crud->restore($key), 'Restauration impossible.');

        return ['message' => 'Restauré.'];
    }

    /**
     * @return array{message: string}
     */
    public function forceDelete(string $slug, mixed $id): array
    {
        $resource = $this->resource($slug, 'forceDelete');
        $crud = $this->crud($resource);
        $key = $this->key($id);
        $model = $crud->find($key, true);

        if ($model === null) {
            throw AdminException::notFound($resource->singular());
        }

        $this->assertEditable($crud, $model);
        $this->guard(fn() => $crud->forceDelete($key), 'Suppression définitive impossible.');

        return ['message' => 'Supprimé définitivement.'];
    }

    /**
     * Action sur plusieurs lignes : delete | restore | force_delete. Les enregistrements
     * système sont ignorés (et comptés dans « skipped »).
     *
     * @param list<mixed> $ids
     * @return array{message: string, affected: int, skipped: int}
     */
    public function bulk(string $slug, string $action, array $ids): array
    {
        $permission = self::BULK_ACTIONS[$action] ?? throw AdminException::badRequest('Action groupée inconnue.');
        $resource = $this->resource($slug, $permission);
        $crud = $this->crud($resource);
        $ids = $this->keys($ids);
        $skipped = $this->systemAmong($crud, $ids);

        $affected = $this->guard(fn(): int => match ($permission) {
            'delete'      => $crud->deleteMany($ids),
            'restore'     => $crud->restoreMany($ids),
            'forceDelete' => $crud->forceDeleteMany($ids),
        }, 'Action groupée impossible.');

        return ['message' => $this->countMessage($affected, $skipped), 'affected' => $affected, 'skipped' => $skipped];
    }

    /**
     * Modification groupée d'UN champ sur plusieurs lignes (statut, rôle, relation...).
     * Refusé pour les mots de passe, les champs « à la création uniquement » et les champs uniques.
     *
     * @param list<mixed> $ids
     * @return array{message: string, affected: int, skipped: int}
     */
    public function bulkUpdate(string $slug, array $ids, string $field, mixed $value): array
    {
        $resource = $this->resource($slug, 'bulkUpdate');
        $crud = $this->crud($resource);
        $definition = $resource->field($field) ?? throw AdminException::badRequest('Champ inconnu.');

        if ($definition->isPassword() || $definition->isOnlyOnCreate() || $definition->hasRule('unique')) {
            throw AdminException::badRequest('Ce champ ne peut pas être modifié en groupe.');
        }

        $ids = $this->keys($ids);
        [$payload, $errors] = $this->buildPayload($resource, $crud, [$field => $value], false, null);

        if ($errors !== []) {
            throw AdminException::validation($errors);
        }

        $skipped = $this->systemAmong($crud, $ids);
        $affected = $this->guard(fn(): int => $crud->withoutRules()->updateMany($ids, $payload), 'Modification groupée impossible.');

        return ['message' => $this->countMessage($affected, $skipped), 'affected' => $affected, 'skipped' => $skipped];
    }

    /**
     * Copie un enregistrement. Les champs à règle « unique » reçoivent une valeur libre
     * (AdminField::copyValue() : « (copie) », « (copie2) »...) ; une copie n'est jamais « système ».
     *
     * @return array{message: string, data: array<string, mixed>}
     */
    public function duplicate(string $slug, mixed $id): array
    {
        $resource = $this->resource($slug, 'duplicate');
        $this->authorize($resource, 'create');
        $crud = $this->crud($resource);
        $key = $this->key($id);
        $source = $crud->find($key);

        if ($source === null) {
            throw AdminException::notFound($resource->singular());
        }

        $rules = new CrudRules($crud->config());
        $overrides = [];

        for ($attempt = 1;; $attempt++) {
            $overrides = $this->copyOverrides($resource, $source, $attempt);

            if (!$this->anyTaken($resource, $rules, $overrides)) {
                break;
            }

            if ($attempt >= 10) {
                throw AdminException::validation([], 'Duplication impossible : aucune valeur libre trouvée pour un champ unique.');
            }
        }

        $copy = $this->guard(fn() => $crud->withoutRules()->duplicate($key, $overrides), 'Duplication impossible.');

        return ['message' => $resource->singular() . ' dupliqué.', 'data' => $this->rowFor($crud, $resource, $copy)];
    }

    /**
     * Inverse un champ booléen (interrupteur en un clic).
     *
     * @return array{message: string, data: array<string, mixed>}
     */
    public function toggle(string $slug, mixed $id, string $field): array
    {
        $resource = $this->resource($slug, 'toggle');
        $definition = $resource->field($field);

        if ($definition === null || !$definition->isToggleable() || $definition->isOnlyOnCreate()) {
            throw AdminException::badRequest('Ce champ ne peut pas être basculé.');
        }

        $crud = $this->crud($resource);
        $key = $this->key($id);
        $model = $crud->find($key);

        if ($model === null) {
            throw AdminException::notFound($resource->singular());
        }

        $this->assertEditable($crud, $model);
        $updated = $this->guard(fn() => $crud->withoutRules()->toggle($key, $field), 'Modification impossible.');

        return ['message' => $definition->label() . ' modifié.', 'data' => $this->rowFor($crud, $resource, $updated)];
    }

    /**
     * Ajuste un champ numérique d'un pas (boutons + / −). $direction : « up » | « down ».
     * La nouvelle valeur doit respecter min / max du champ. Opération atomique (SQL).
     *
     * @return array{message: string, data: array<string, mixed>}
     */
    public function adjust(string $slug, mixed $id, string $field, string $direction): array
    {
        $resource = $this->resource($slug, 'adjust');
        $definition = $resource->field($field);

        if ($definition === null || !$definition->isAdjustable() || $definition->isOnlyOnCreate()) {
            throw AdminException::badRequest('Ce champ ne peut pas être ajusté.');
        }

        $up = match (strtolower(trim($direction))) {
            'up', '+', '1'    => true,
            'down', '-', '-1' => false,
            default           => throw AdminException::badRequest('Direction invalide (up ou down).'),
        };

        $crud = $this->crud($resource);
        $key = $this->key($id);
        $model = $crud->find($key);

        if ($model === null) {
            throw AdminException::notFound($resource->singular());
        }

        $this->assertEditable($crud, $model);

        $step = $definition->adjustStep();
        $next = (int) $model->getAttribute($field) + ($up ? $step : -$step);
        $error = $definition->validate($next);

        if ($error !== null) {
            throw AdminException::validation([$field => $error], $error);
        }

        $this->guard(
            fn(): int => $up ? $crud->increment($key, $field, $step) : $crud->decrement($key, $field, $step),
            'Ajustement impossible.'
        );

        $fresh = $crud->find($key) ?? $model;

        return ['message' => $definition->label() . ' ajusté.', 'data' => $this->rowFor($crud, $resource, $fresh)];
    }

    // --- Export / import -----------------------------------------------------------------------------------------

    /**
     * Prépare un export en flux. Paramètres : format (csv|json|ndjson), columns (liste de champs),
     * excel (CSV compatible Excel), labels (libellés au lieu des valeurs brutes), plus les
     * paramètres de list() (search, filters, scope, sort, trashed).
     *
     * L'appelant envoie les en-têtes puis appelle « stream » avec php://output :
     *
     *   $export = $admin->export('users', $_GET);
     *   foreach ($export['headers'] as $name => $value) { header("{$name}: {$value}"); }
     *   $export['stream'](fopen('php://output', 'wb'));
     *
     * @param array<string, mixed> $query
     * @return array{filename: string, content_type: string, headers: array<string, string>, stream: Closure(resource|Closure): int}
     */
    public function export(string $slug, array $query): array
    {
        $resource = $this->resource($slug, 'export');
        $crud = $this->crud($resource);
        $format = strtolower((string) ($query['format'] ?? 'csv'));

        if (!in_array($format, CrudExporter::FORMATS, true)) {
            throw AdminException::badRequest('Format d\'export inconnu.');
        }

        $exporter = $crud->exporter()
            ->format($format)
            ->params($this->listParams($resource, $crud, $query))
            ->columns($this->exportColumns($resource, $crud->config(), $query['columns'] ?? null))
            ->limit($resource->getExportLimit());

        if (filter_var($query['excel'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $exporter->excel();
        }

        if (filter_var($query['labels'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $this->applyLabelFormatters($exporter, $resource);
        }

        $headers = $exporter->headers($resource->slug());
        preg_match('/filename="([^"]+)"/', $headers['Content-Disposition'], $match);

        return [
            'filename'     => $match[1] ?? $exporter->filename($resource->slug()),
            'content_type' => $exporter->contentType(),
            'headers'      => $headers,
            'stream'       => fn($output): int => $this->guard(static fn(): int => $exporter->stream($output), 'Export impossible.'),
        ];
    }

    /**
     * Modèle de fichier d'import : une ligne d'en-tête avec les champs importables.
     *
     * @return array{filename: string, content: string}
     */
    public function importTemplate(string $slug): array
    {
        $resource = $this->resource($slug, 'import');
        $names = array_map(static fn(AdminField $field): string => $field->name(), $resource->getFields());

        return ['filename' => $resource->slug() . '-modele.csv', 'content' => "\xEF\xBB\xBF" . implode(',', $names) . "\r\n"];
    }

    /**
     * Import CSV. Entrée : « path » (fichier téléversé) ou « content » (texte), dry_run (vrai par
     * défaut : simulation), atomic (tout ou rien), delimiter (détecté si absent).
     *
     * Chaque ligne est validée comme le formulaire (AdminField + règles) puis créée via le CRUD
     * (hooks, audit). Colonnes reconnues par nom de champ OU par libellé (« Nom », « E-mail »).
     * Une valeur booléenne s'écrit 1/0, oui/non, true/false.
     *
     * @param array<string, mixed> $input
     * @return array{message: string, report: array<string, mixed>}
     */
    public function import(string $slug, array $input): array
    {
        $resource = $this->resource($slug, 'import');
        $this->authorize($resource, 'create');
        $crud = $this->crud($resource);
        $dryRun = filter_var($input['dry_run'] ?? true, FILTER_VALIDATE_BOOLEAN);
        $atomic = filter_var($input['atomic'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $path = is_string($input['path'] ?? null) && $input['path'] !== '' ? $input['path'] : null;
        $content = is_string($input['content'] ?? null) ? $input['content'] : null;

        if ($path === null && ($content === null || $content === '')) {
            throw AdminException::badRequest('Aucun fichier à importer.');
        }

        $size = $path !== null ? (is_file($path) ? (int) filesize($path) : -1) : strlen((string) $content);

        if ($size < 0) {
            throw AdminException::badRequest('Fichier illisible.');
        }

        if ($size > self::MAX_IMPORT_BYTES) {
            throw AdminException::badRequest('Fichier trop volumineux (' . (self::MAX_IMPORT_BYTES / 1024 / 1024) . ' Mo maximum).');
        }

        $names = [];
        $labels = [];
        $required = [];

        foreach ($resource->getFields() as $field) {
            $names[] = $field->name();
            $labels[$field->label()] = $field->name();

            if ($field->isRequired() && $field->type() !== 'boolean') {
                $required[] = $field->name();
            }
        }

        $importer = $crud->withoutRules()->importer()
            ->dryRun($dryRun)
            ->atomic($atomic)
            ->maxRows($resource->getImportLimit())
            ->only(...$names)
            ->columns($labels)
            ->requireColumns(...$required)
            ->validateUsing(fn(array $row): array => $this->importRow($resource, $crud, $row));

        $delimiter = $input['delimiter'] ?? null;

        if (is_string($delimiter) && mb_strlen($delimiter) === 1) {
            $importer->delimiter($delimiter);
        }

        $report = $this->guard(
            static fn() => $path !== null ? $importer->fromFile($path) : $importer->fromString((string) $content),
            'Import impossible.'
        );

        if ($report->fatal !== null) {
            throw AdminException::validation([], $report->fatal);
        }

        $message = match (true) {
            $report->dryRun      => "Simulation : {$report->valid} ligne(s) valide(s), {$report->failed} en erreur sur {$report->total}.",
            $report->rolledBack  => "Import annulé : {$report->failed} ligne(s) en erreur, aucune insertion.",
            $report->failed > 0  => "{$report->inserted} ligne(s) importée(s), {$report->failed} en erreur.",
            default              => "{$report->inserted} ligne(s) importée(s).",
        };

        return ['message' => $message, 'report' => $report->toArray()];
    }

    // --- Statistiques / purge / seed -----------------------------------------------------------------------------------

    /**
     * Statistiques d'une ressource. Seule la vue d'ensemble est toujours calculée ; le reste
     * dépend des paramètres (chaque bloc n'est renvoyé que s'il a un sens pour la ressource).
     *
     * Paramètres :
     *  - trashed    : « with » | « only » (corbeille, si le modèle l'utilise et que l'utilisateur peut la voir) ;
     *  - by, limit  : répartition d'un champ select / booléen / relation, 3 à 50 valeurs (10 par défaut) ;
     *  - period     : day | week | month | year ; from, to : plage « Y-m-d » (défaut selon la période) ;
     *  - metric     : champ numérique sommé par période (vide = nombre de lignes) ;
     *  - growth_days: 7 | 30 | 90 (comparaison avec la période précédente) ;
     *  - quality    : vrai = taux de remplissage par champ ;
     *  - duplicates : champ sur lequel chercher les valeurs en double.
     *
     * Blocs renvoyés : overview, growth, numeric, distribution, timeline, quality, duplicates.
     *
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    public function stats(string $slug, array $query): array
    {
        $resource = $this->resource($slug, 'stats');
        $crud = $this->crud($resource);
        $config = $crud->config();
        $stats = $crud->stats();

        $trashed = (string) ($query['trashed'] ?? '');

        if ($config->usesSoftDeletes() && $this->canSeeTrashed($resource)) {
            if ($trashed === 'with') {
                $stats = $stats->withTrashed();
            } elseif ($trashed === 'only') {
                $stats = $stats->onlyTrashed();
            }
        }

        return $this->guard(function () use ($resource, $config, $stats, $query): array {
            $result = ['overview' => $stats->overview()];
            $names = static fn(array $fields): array => array_map(static fn(AdminField $f): string => $f->name(), $fields);

            // Évolution par rapport à la période précédente.
            if ($config->usesTimestamps()) {
                $days = (int) ($query['growth_days'] ?? 30);
                $days = in_array($days, [7, 30, 90], true) ? $days : 30;
                $result['growth'] = ['days' => $days] + $stats->growth($days);
            }

            // Chiffres clés des champs numériques.
            $numeric = $this->statFields($resource, ['number', 'decimal']);

            if ($numeric !== []) {
                $result['numeric'] = array_map(
                    static fn(AdminField $f): array => ['field' => $f->name(), 'label' => $f->label()] + $stats->summary($f->name()),
                    array_slice($numeric, 0, 5)
                );
            }

            // Répartition.
            $groupable = $this->statFields($resource, ['select', 'boolean', 'relation']);
            $by = (string) ($query['by'] ?? '');

            if ($by !== '' && !in_array($by, $names($groupable), true)) {
                throw AdminException::badRequest('Répartition impossible sur ce champ.');
            }

            $by = $by !== '' ? $by : ($groupable[0] ?? null)?->name();

            if ($by !== null) {
                $limit = max(3, min(50, (int) ($query['limit'] ?? 10)));
                $result['distribution'] = ['field' => $by, 'limit' => $limit, 'rows' => $this->distribution($resource, $stats, $by, $limit)];
            }

            // Évolution dans le temps.
            if ($config->usesTimestamps()) {
                $period = in_array($query['period'] ?? '', ['day', 'week', 'month', 'year'], true) ? (string) $query['period'] : 'day';
                [$from, $to] = $this->statsRange($period, $query);
                $metric = (string) ($query['metric'] ?? '');

                if ($metric !== '' && !in_array($metric, $names($numeric), true)) {
                    throw AdminException::badRequest('Métrique inconnue.');
                }

                $series = [];
                $peak = null;
                $total = 0;

                foreach ($stats->timeline($period, $from, $to, null, $metric !== '' ? $metric : null) as $label => $value) {
                    $point = ['period' => (string) $label, 'value' => $value];
                    $series[] = $point;
                    $total += $value;

                    if ($peak === null || $value > $peak['value']) {
                        $peak = $point;
                    }
                }

                $result['timeline'] = [
                    'period'  => $period,
                    'metric'  => $metric !== '' ? $metric : null,
                    'from'    => $from,
                    'to'      => $to,
                    'rows'    => $series,
                    'summary' => [
                        'total'   => $total,
                        'average' => $series === [] ? 0 : round($total / count($series), 2),
                        'peak'    => $peak,
                    ],
                ];
            }

            // Taux de remplissage (valeurs NULL) des champs listés.
            if (filter_var($query['quality'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                $total = (int) $result['overview']['total'];
                $rows = [];

                foreach (array_slice($this->statFields($resource, null), 0, 20) as $field) {
                    $empty = min($total, $stats->nullCount($field->name()));
                    $rows[] = [
                        'field'   => $field->name(),
                        'label'   => $field->label(),
                        'empty'   => $empty,
                        'filled'  => $total - $empty,
                        'percent' => $total > 0 ? round(($total - $empty) / $total * 100, 1) : 100.0,
                    ];
                }

                $result['quality'] = ['total' => $total, 'rows' => $rows];
            }

            // Valeurs en double.
            $duplicates = (string) ($query['duplicates'] ?? '');

            if ($duplicates !== '') {
                if (!in_array($duplicates, $names($this->statFields($resource, self::DUPLICABLE_TYPES)), true)) {
                    throw AdminException::badRequest('Recherche de doublons impossible sur ce champ.');
                }

                $result['duplicates'] = ['field' => $duplicates, 'rows' => $stats->duplicates($duplicates, 20)];
            }

            return $result;
        }, 'Statistiques indisponibles.');
    }

    /**
     * Purge. Actions : trashed (days facultatif) | older_than (days) | keep_latest (keep).
     * Par défaut simulation (dry_run = true) ; une suppression réelle exige confirm = identifiant de la ressource.
     * Les enregistrements système sont toujours épargnés.
     *
     * @param array<string, mixed> $input
     * @return array{message: string, count: int, dry_run: bool}
     */
    public function purge(string $slug, array $input): array
    {
        $resource = $this->resource($slug, 'purge');
        $crud = $this->crud($resource);
        $dryRun = filter_var($input['dry_run'] ?? true, FILTER_VALIDATE_BOOLEAN);

        if (!$dryRun && ($input['confirm'] ?? '') !== $resource->slug()) {
            throw AdminException::badRequest("Confirmation requise : saisissez « {$resource->slug()} ».");
        }

        $purger = $crud->purge()->dryRun($dryRun);
        $days = (int) ($input['days'] ?? 0);
        $keep = (int) ($input['keep'] ?? 0);

        $count = $this->guard(fn(): int => match ((string) ($input['action'] ?? '')) {
            'trashed'     => $purger->trashed($days > 0 ? $days : null),
            'older_than'  => $days >= 1 ? $purger->olderThan($days) : throw AdminException::badRequest('Indiquez un nombre de jours (1 minimum).'),
            'keep_latest' => $keep >= 1 ? $purger->keepLatest($keep) : throw AdminException::badRequest('Indiquez le nombre de lignes à conserver (1 minimum).'),
            default       => throw AdminException::badRequest('Action de purge inconnue.'),
        }, 'Purge impossible.');

        return [
            'message' => $dryRun ? "{$count} ligne(s) seraient supprimées." : "{$count} ligne(s) supprimée(s) définitivement.",
            'count'   => $count,
            'dry_run' => $dryRun,
        ];
    }

    /**
     * Génère des lignes aléatoires (AutoSeeder), plafonné par AdminResource::seedLimit().
     *
     * @param array<string, mixed> $input
     * @return array{message: string, inserted: int}
     */
    public function seed(string $slug, array $input): array
    {
        $resource = $this->resource($slug, 'seed');
        $crud = $this->crud($resource);
        $count = max(1, min((int) ($input['count'] ?? 10), $resource->getSeedLimit()));

        $before = $crud->stats()->withTrashed()->count();
        $this->guard(fn() => $crud->seeder()->seed($count), 'Génération impossible.');
        $inserted = max(0, $crud->stats()->withTrashed()->count() - $before);

        return ['message' => "{$inserted} ligne(s) générée(s).", 'inserted' => $inserted];
    }
    /**
     * Remplace un texte dans UN champ texte, sur une sélection (« ids ») ou sur le résultat
     * de la liste courante (search, filters, scope, trashed). Simulation par défaut.
     *
     * Entrée : field, find, replace, case_sensitive, dry_run (vrai par défaut), ids (facultatif).
     * Chaque ligne modifiée passe par update() : validation, hooks et journal d'audit.
     * Les enregistrements système sont ignorés ; une ligne devenue invalide est rapportée, pas écrite.
     *
     * @param array<string, mixed> $input
     * @return array{message: string, dry_run: bool, matched: int, occurrences: int, affected: int, skipped: int, failed: list<array<string, mixed>>, samples: list<array<string, mixed>>}
     */
    public function findReplace(string $slug, array $input): array
    {
        $resource = $this->resource($slug, 'findReplace');
        $crud = $this->crud($resource);
        $config = $crud->config();
        $name = (string) ($input['field'] ?? '');
        $definition = $resource->field($name) ?? throw AdminException::badRequest('Champ inconnu.');

        if (
            !in_array($definition->type(), ['text', 'textarea', 'email'], true)
            || $definition->isOnlyOnCreate()
            || $definition->hasRule('unique')
        ) {
            throw AdminException::badRequest('Ce champ ne peut pas être modifié par remplacement.');
        }

        $find = (string) ($input['find'] ?? '');

        if ($find === '' || mb_strlen($find) > 255) {
            throw AdminException::badRequest('Indiquez le texte à rechercher (255 caractères maximum).');
        }

        $replace = mb_substr((string) ($input['replace'] ?? ''), 0, 255);
        $sensitive = filter_var($input['case_sensitive'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $dryRun = filter_var($input['dry_run'] ?? true, FILTER_VALIDATE_BOOLEAN);

        $models = is_array($input['ids'] ?? null)
            ? $this->guard(fn() => $crud->findMany($this->keys($input['ids'])), 'Sélection indisponible.')
            : $this->guard(
                fn() => $crud->list([...$this->listParams($resource, $crud, $input), 'limit' => self::MAX_REPLACE + 1]),
                'Liste indisponible.'
            );

        if (count($models) > self::MAX_REPLACE) {
            throw AdminException::badRequest('Trop de lignes concernées (' . self::MAX_REPLACE . ' maximum) : affinez les filtres.');
        }

        $titleField = $resource->getTitleField($config->primaryKey());
        $changes = [];
        $samples = [];
        $failed = [];
        $skipped = 0;
        $occurrences = 0;

        foreach ($models as $model) {
            if ($config->isSystem($model)) {
                $skipped++;

                continue;
            }

            $old = (string) ($model->getAttribute($name) ?? '');
            $count = 0;
            $new = $sensitive ? str_replace($find, $replace, $old, $count) : str_ireplace($find, $replace, $old, $count);

            if ($count === 0 || $new === $old) {
                continue;
            }

            $title = (string) ($model->getAttribute($titleField) ?? $model->getKey());
            [$payload, $errors] = $this->buildPayload($resource, $crud, [$name => $new], false, $model->getKey());

            if ($errors !== []) {
                $failed[] = ['id' => $model->getKey(), 'title' => $title, 'error' => (string) reset($errors)];

                continue;
            }

            $occurrences += $count;
            $changes[$model->getKey()] = $payload;

            if (count($samples) < 10) {
                $samples[] = ['id' => $model->getKey(), 'title' => $title, 'from' => mb_substr($old, 0, 200), 'to' => mb_substr($new, 0, 200)];
            }
        }

        $affected = 0;

        if (!$dryRun && $changes !== []) {
            $writer = $crud->withoutRules();
            $affected = $this->guard(
                fn(): int => (int) $writer->transaction(static function () use ($writer, $changes): int {
                    $done = 0;

                    foreach ($changes as $id => $payload) {
                        $writer->update($id, $payload);
                        $done++;
                    }

                    return $done;
                }),
                'Remplacement impossible.'
            );
        }

        $matched = count($changes);
        $message = $dryRun
            ? "Simulation : {$occurrences} occurrence(s) dans {$matched} ligne(s) seraient remplacées."
            : "{$affected} ligne(s) modifiée(s) ({$occurrences} occurrence(s)).";

        if ($failed !== []) {
            $message .= ' ' . count($failed) . ' ligne(s) ignorée(s) car le résultat serait invalide.';
        }

        return [
            'message' => $message,
            'dry_run' => $dryRun,
            'matched' => $matched,
            'occurrences' => $occurrences,
            'affected' => $affected,
            'skipped' => $skipped,
            'failed' => array_slice($failed, 0, 20),
            'samples' => $samples,
        ];
    }
    // --- Interne : autorisation ----------------------------------------------------------------------------------------------

    private function resource(string $slug, string $action): AdminResource
    {
        $resource = AdminRegistry::get($slug);
        $this->authorize($resource, $action);

        return $resource;
    }

    /**
     * Action désactivée = comme si elle n'existait pas (404) ; permission refusée = 403.
     */
    private function authorize(AdminResource $resource, string $action): void
    {
        if (!$this->available($resource, $action)) {
            throw AdminException::notFound('Action');
        }

        if (!($this->can)($resource->permissionFor($action))) {
            throw AdminException::forbidden();
        }
    }

    private function available(AdminResource $resource, string $action): bool
    {
        if (!$resource->isEnabled($action)) {
            return false;
        }

        // L'historique (et son retour arrière) n'existent que si la ressource journalise ses opérations.
        return !in_array($action, ['history', 'revert'], true) || $resource->isAudited();
    }
    private function allowed(AdminResource $resource, string $action): bool
    {
        return $this->available($resource, $action) && ($this->can)($resource->permissionFor($action));
    }

    private function canSeeTrashed(AdminResource $resource): bool
    {
        return $this->allowed($resource, 'restore') || $this->allowed($resource, 'forceDelete');
    }

    /**
     * Enregistrement système : lecture seule dans le panneau.
     */
    private function assertEditable(CrudService $crud, Model $model): void
    {
        if ($crud->config()->isSystem($model)) {
            throw AdminException::system();
        }
    }

    // --- Interne : configuration CRUD ------------------------------------------------------------------------------------------

    /**
     * Applique à Crud::for() la configuration déduite des champs, puis celle de la ressource
     * (une seule fois par service CRUD et par ressource : les hooks ne sont pas empilés).
     */
    private function crud(AdminResource $resource): CrudService
    {
        $crud = Crud::for($resource->model());
        self::$booted ??= new WeakMap();
        $done = self::$booted[$crud] ?? [];

        if (isset($done[$resource->slug()])) {
            return $crud;
        }

        $config = $crud->config();
        $fields = $resource->getFields();
        $names = static fn(array $list): array => array_map(static fn(AdminField $f): string => $f->name(), $list);
        $listed = $names(array_filter($fields, static fn(AdminField $f): bool => $f->isListed()));

        $queryable = [$config->primaryKey(), ...$listed];

        if ($config->usesTimestamps()) {
            $queryable[] = $config->createdAtColumn();
        }

        $crud->fillable($names($fields))
            ->exclude($names(array_filter($fields, static fn(AdminField $f): bool => $f->isPassword())))
            ->required($names(array_filter($fields, static fn(AdminField $f): bool => $f->isRequired())))
            ->immutable($names(array_filter($fields, static fn(AdminField $f): bool => $f->isOnlyOnCreate())))
            ->searchable($names(array_filter($fields, static fn(AdminField $f): bool => $f->isSearchable())))
            ->sortable($queryable)
            ->filterable($queryable)
            ->defaultSort('-' . ($config->usesTimestamps() ? $config->createdAtColumn() : $config->primaryKey()));

        $rules = [];

        foreach ($fields as $field) {
            if ($field->getRules() !== []) {
                $rules[$field->name()] = $field->getRules();
            }
        }

        if ($rules !== []) {
            $crud->rules($rules);
        }

        if ($resource->isAudited()) {
            $crud->audit();
        }

        $configure = $resource->configureCallback();

        if ($configure !== null) {
            $configure($crud);
        }

        self::$booted[$crud] = [...$done, $resource->slug() => true];

        return $crud;
    }

    private function locks(AdminResource $resource, CrudConfig $config): bool
    {
        return $resource->usesOptimisticLock() && $config->usesTimestamps();
    }

    /**
     * Version attendue pour le verrou optimiste (null : verrou inactif pour cette ressource).
     *
     * @param array<string, mixed> $data
     */
    private function requestedVersion(AdminResource $resource, CrudConfig $config, array $data): ?string
    {
        if (!$this->locks($resource, $config)) {
            return null;
        }

        if (!array_key_exists('_version', $data) || !is_scalar($data['_version'])) {
            throw AdminException::badRequest('Version de l\'enregistrement manquante : rechargez-le avant de modifier.');
        }

        $version = (string) $data['_version'];

        return $version === '' ? null : $version;
    }

    /**
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    private function listParams(AdminResource $resource, CrudService $crud, array $query): array
    {
        $params = [
            'page'     => max(1, (int) ($query['page'] ?? 1)),
            'per_page' => isset($query['per_page']) ? (int) $query['per_page'] : null,
            'search'   => mb_substr(trim((string) ($query['search'] ?? '')), 0, 100),
            'sort'     => is_string($query['sort'] ?? null) ? $query['sort'] : null,
        ];

        $trashed = (string) ($query['trashed'] ?? '');

        if (in_array($trashed, ['with', 'only'], true) && $crud->config()->usesSoftDeletes() && $this->canSeeTrashed($resource)) {
            $params['trashed'] = $trashed;
        }

        $scope = is_string($query['scope'] ?? null) ? trim($query['scope']) : '';

        if ($scope !== '') {
            if (!$crud->config()->hasScope($scope)) {
                throw AdminException::badRequest('Filtre inconnu.');
            }

            $params['scope'] = $scope;
        }

        $params['filters'] = $this->sanitizeFilters($resource, $crud->config(), $query['filters'] ?? []);

        return $params;
    }

    // --- Interne : filtres -----------------------------------------------------------------------------------------------------

    /**
     * Normalise les filtres reçus de l'interface (opérateurs connus, valeurs scalaires, bornes de dates).
     * Les champs non filtrables sont écartés ensuite par CrudService.
     *
     * @return array<string, mixed>
     */
    private function sanitizeFilters(AdminResource $resource, CrudConfig $config, mixed $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }

        $clean = [];

        foreach ($raw as $field => $spec) {
            if (count($clean) >= self::MAX_FILTERS) {
                break;
            }

            $field = (string) $field;
            $type = $this->filterType($resource, $config, $field);

            if (!is_array($spec)) {
                $value = $this->scalar($spec);

                if ($value !== null) {
                    $clean[$field] = $this->typed($value, $type);
                }

                continue;
            }

            if (array_is_list($spec)) {
                $values = $this->scalars($spec, $type);

                if ($values !== []) {
                    $clean[$field] = $values;
                }

                continue;
            }

            $operators = [];

            foreach ($spec as $operator => $value) {
                $operator = strtolower((string) $operator);

                if (!in_array($operator, self::FILTER_OPERATORS, true)) {
                    continue;
                }

                $normalised = $this->operatorValue($operator, $value, $type);

                if ($normalised !== null) {
                    $operators[$operator] = $normalised;
                }
            }

            if ($operators !== []) {
                $clean[$field] = $operators;
            }
        }

        return $clean;
    }

    private function operatorValue(string $operator, mixed $value, ?string $type): mixed
    {
        switch ($operator) {
            case 'null':
                return filter_var(is_scalar($value) ? $value : false, FILTER_VALIDATE_BOOLEAN);
            case 'in':
            case 'not_in':
                $values = $this->scalars(is_array($value) ? $value : [$value], $type);

                return $values === [] ? null : $values;
            case 'between':
                $range = is_array($value) ? array_values($value) : [];
                $low = $this->scalar($range[0] ?? null);
                $high = $this->scalar($range[1] ?? null);

                if ($low === null || $high === null) {
                    return null;
                }

                return [$this->typed($low, $type), $this->upperBound($this->typed($high, $type), $type)];
            case 'like':
            case 'not_like':
                $text = $this->scalar($value);

                return $text === null ? null : '%' . mb_substr($text, 0, 100) . '%';
            default:
                $scalar = $this->scalar($value);

                if ($scalar === null) {
                    return null;
                }

                $typed = $this->typed($scalar, $type);

                return $operator === 'lte' ? $this->upperBound($typed, $type) : $typed;
        }
    }

    /**
     * Valeur scalaire non vide (texte de 255 caractères au plus), sinon null.
     */
    private function scalar(mixed $value): ?string
    {
        if (!is_scalar($value) || is_bool($value)) {
            return null;
        }

        $text = trim((string) $value);

        return $text === '' ? null : mb_substr($text, 0, 255);
    }

    /**
     * @param array<array-key, mixed> $values
     * @return list<string|int>
     */
    private function scalars(array $values, ?string $type): array
    {
        $clean = [];

        foreach ($values as $value) {
            $scalar = $this->scalar($value);

            if ($scalar !== null) {
                $clean[] = $this->typed($scalar, $type);
            }

            if (count($clean) >= self::MAX_FILTER_VALUES) {
                break;
            }
        }

        return $clean;
    }

    /**
     * Booléen : 1 / 0 (accepte true, false, oui, non...).
     */
    private function typed(string $value, ?string $type): string|int
    {
        if ($type === 'boolean') {
            $word = strtolower($value);

            return in_array($word, self::TRUE_WORDS, true) ? 1 : (in_array($word, self::FALSE_WORDS, true) ? 0 : $value);
        }

        return $value;
    }

    /**
     * « 2025-03-31 » comme borne haute d'un datetime : jusqu'à la fin de la journée.
     */
    private function upperBound(string|int $value, ?string $type): string|int
    {
        if ($type === 'datetime' && is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
            return $value . ' 23:59:59';
        }

        return $value;
    }

    private function filterType(AdminResource $resource, CrudConfig $config, string $field): ?string
    {
        if ($field === $config->primaryKey()) {
            return 'number';
        }

        if ($config->usesTimestamps() && $field === $config->createdAtColumn()) {
            return 'datetime';
        }

        return $resource->field($field)?->type();
    }

    /**
     * Filtres proposés par l'interface : champs listés (hors mot de passe), clé primaire, date de création.
     *
     * @return list<array<string, mixed>>
     */
    private function filterDescriptors(AdminResource $resource, CrudConfig $config): array
    {
        $descriptors = [$this->descriptor($config->primaryKey(), 'ID', 'number', [], false)];

        foreach ($resource->getFields() as $field) {
            if (!$field->isListed() || $field->isPassword() || $field->type() === 'json') {
                continue;
            }

            $descriptors[] = $this->descriptor(
                $field->name(),
                $field->label(),
                $field->type(),
                $field->toArray()['options'],
                $field->isRelation()
            );
        }

        if ($config->usesTimestamps()) {
            $descriptors[] = $this->descriptor($config->createdAtColumn(), 'Créé le', 'datetime', [], false);
        }

        return $descriptors;
    }

    /**
     * @param list<array{value: string, label: string}> $options
     * @return array<string, mixed>
     */
    private function descriptor(string $key, string $label, string $type, array $options, bool $remote): array
    {
        $family = match ($type) {
            'text', 'textarea', 'email'   => 'text',
            'number', 'decimal'           => 'number',
            'date', 'datetime'            => 'date',
            default                       => $type,
        };

        return [
            'key'       => $key,
            'label'     => $label,
            'type'      => $type,
            'operators' => self::OPERATORS_BY_TYPE[$family] ?? ['eq'],
            'options'   => $options,
            'remote'    => $remote,
        ];
    }

    // --- Interne : statistiques ---------------------------------------------------------------------------------------------------

    /**
     * Champs sur lesquels les statistiques sont possibles : listés (donc filtrables), hors mot de passe
     * et JSON. $types restreint par type (null = tous).
     *
     * @param list<string>|null $types
     * @return list<AdminField>
     */
    private function statFields(AdminResource $resource, ?array $types): array
    {
        return array_values(array_filter(
            $resource->getFields(),
            static fn(AdminField $f): bool => $f->isListed()
                && !$f->isPassword()
                && $f->type() !== 'json'
                && ($types === null || in_array($f->type(), $types, true))
        ));
    }

    /**
     * @param list<string> $types
     * @return list<array{name: string, label: string, type: string}>
     */
    private function statDescriptors(AdminResource $resource, array $types): array
    {
        return array_map(
            static fn(AdminField $f): array => ['name' => $f->name(), 'label' => $f->label(), 'type' => $f->type()],
            $this->statFields($resource, $types)
        );
    }

    /**
     * Répartition d'un champ ; pour une relation, chaque ligne reçoit son libellé (« label »).
     *
     * @return list<array<string, mixed>>
     */
    private function distribution(AdminResource $resource, \Core\Database\Crud\CrudStatistics $stats, string $field, int $limit): array
    {
        $rows = $stats->countBy($field, $limit);
        $definition = $resource->field($field);

        if ($definition === null || !$definition->isRelation()) {
            return $rows;
        }

        $values = [];

        foreach ($rows as $row) {
            if (is_scalar($row['value']) && $row['value'] !== '') {
                $values[] = $row['value'];
            }
        }

        $labels = $values === [] ? [] : $definition->relationLabels($values);

        return array_map(
            static fn(array $row): array => $row + ['label' => is_scalar($row['value']) ? ($labels[(string) $row['value']] ?? null) : null],
            $rows
        );
    }

    /**
     * Plage de la courbe : « from » / « to » (Y-m-d) fournis, sinon fenêtre par défaut de la période.
     *
     * @param array<string, mixed> $query
     * @return array{0: string, 1: string}
     */
    private function statsRange(string $period, array $query): array
    {
        $valid = static fn(mixed $value): ?string => is_string($value)
            && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1
            && strtotime($value) !== false ? $value : null;

        $from = $valid($query['from'] ?? null);
        $to = $valid($query['to'] ?? null);

        if ($from === null && $to === null) {
            $to = date('Y-m-d');
            $from = match ($period) {
                'week'  => date('Y-m-d', strtotime('-11 weeks')),
                'month' => date('Y-m-01', strtotime('first day of -11 months')),
                'year'  => date('Y-01-01', strtotime('-4 years')),
                default => date('Y-m-d', strtotime('-29 days')),
            };
        } else {
            $to ??= date('Y-m-d');
            $from ??= date('Y-m-d', strtotime($to . ' -29 days'));
        }

        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        $days = (int) ((strtotime($to) - strtotime($from)) / 86400);
        $max = ['day' => 366, 'week' => 1830, 'month' => 3660, 'year' => 7320][$period];

        if ($days > $max) {
            throw AdminException::badRequest('Plage trop longue pour ce regroupement : choisissez une période plus large (semaine, mois, année).');
        }

        return [$from, $to];
    }

    // --- Interne : données ---------------------------------------------------------------------------------------------------------

    /**
     * Valide et convertit les données saisies : AdminField (type, longueur, relation), puis
     * règles déclaratives sur les valeurs SAISIES (avant casting / hash). Ne lève pas
     * d'exception : retourne les erreurs (utilisé aussi par l'import, ligne par ligne).
     *
     * @param array<string, mixed> $data
     * @return array{0: array<string, mixed>, 1: array<string, string>} [données prêtes à écrire, erreurs par champ]
     */
    private function buildPayload(AdminResource $resource, CrudService $crud, array $data, bool $creating, int|string|null $ignoreId): array
    {
        $errors = [];
        $payload = [];
        $entered = [];

        foreach ($resource->getFields() as $field) {
            $name = $field->name();

            if (!$creating && $field->isOnlyOnCreate()) {
                continue;
            }

            if (!array_key_exists($name, $data)) {
                if ($creating) {
                    $error = $field->validate(null);

                    if ($error !== null) {
                        $errors[$name] = $error;
                    } elseif ($field->type() === 'boolean') {
                        $payload[$name] = $field->cast(false);
                    }
                }

                continue;
            }

            $value = $data[$name];

            // Mot de passe laissé vide à la mise à jour : inchangé.
            if (!$creating && $field->isPassword() && ($value === null || $value === '')) {
                continue;
            }

            $error = $field->validate($value);

            if ($error !== null) {
                $errors[$name] = $error;

                continue;
            }

            $entered[$name] = $value;
            $payload[$name] = $field->cast($value);
        }

        foreach ($crud->validate($entered, $creating, $ignoreId) as $field => $message) {
            $errors[(string) $field] ??= $message;
        }

        return [$payload, $errors];
    }

    /**
     * Ligne d'un fichier d'import : mots booléens (oui / non...) normalisés, puis même validation que le formulaire.
     *
     * @param array<string, string> $row
     * @return array{0: array<string, mixed>, 1: array<string, string>}
     */
    private function importRow(AdminResource $resource, CrudService $crud, array $row): array
    {
        $extra = [];

        foreach ($resource->getFields() as $field) {
            $name = $field->name();

            if ($field->type() !== 'boolean' || !isset($row[$name]) || $row[$name] === '') {
                continue;
            }

            $word = strtolower(trim($row[$name]));

            if (in_array($word, self::TRUE_WORDS, true)) {
                $row[$name] = '1';
            } elseif (in_array($word, self::FALSE_WORDS, true)) {
                $row[$name] = '0';
            } else {
                $extra[$name] = 'Valeur booléenne attendue (oui / non, 1 / 0).';
            }
        }

        [$payload, $errors] = $this->buildPayload($resource, $crud, $row, true, null);

        return [$payload, $errors + $extra];
    }

    /**
     * Ligne « publique » (champs exclus retirés) + métadonnées :
     * _title, _trashed, _system, _version (verrou optimiste), _labels (champs relation).
     *
     * @param array<string, array<string, string>> $labels Libellés de relation, par champ.
     * @return array<string, mixed>
     */
    private function row(CrudService $crud, AdminResource $resource, Model $model, array $labels = []): array
    {
        $config = $crud->config();
        $titleField = $resource->getTitleField($config->primaryKey());
        $row = $crud->present($model);
        $row['_title'] = (string) ($model->getAttribute($titleField) ?? $model->getKey());
        $row['_trashed'] = $model->isTrashed();
        $row['_system'] = $config->isSystem($model);
        $row['_version'] = $config->usesTimestamps() ? (string) $model->getAttribute($config->updatedAtColumn()) : null;

        $relations = [];

        foreach ($resource->getFields() as $field) {
            if (!$field->isRelation()) {
                continue;
            }

            $value = $model->getAttribute($field->name());

            if (is_scalar($value) && $value !== '') {
                $relations[$field->name()] = $labels[$field->name()][(string) $value] ?? null;
            }
        }

        if ($relations !== []) {
            $row['_labels'] = $relations;
        }

        return $row;
    }

    /**
     * Ligne d'un modèle isolé (libellés de relation chargés pour elle seule).
     *
     * @return array<string, mixed>
     */
    private function rowFor(CrudService $crud, AdminResource $resource, Model $model): array
    {
        return $this->row($crud, $resource, $model, $this->relationLabels($resource, [$model]));
    }

    /**
     * Libellés des champs relation pour un ensemble de modèles : une requête par champ relation.
     *
     * @param list<Model> $models
     * @return array<string, array<string, string>>
     */
    private function relationLabels(AdminResource $resource, array $models): array
    {
        $maps = [];

        foreach ($resource->getFields() as $field) {
            if (!$field->isRelation()) {
                continue;
            }

            $values = [];

            foreach ($models as $model) {
                $value = $model->getAttribute($field->name());

                if (is_scalar($value) && $value !== '') {
                    $values[] = $value;
                }
            }

            $maps[$field->name()] = $field->relationLabels($values);
        }

        return $maps;
    }

    /**
     * Version courante d'une ligne pour l'écran de résolution d'un conflit (null si supprimée entre-temps).
     *
     * @return array<string, mixed>|null
     */
    private function currentSnapshot(CrudService $crud, AdminResource $resource, int|string|null $key): ?array
    {
        if ($key === null) {
            return null;
        }

        try {
            $model = $crud->find($key, true);

            return $model === null ? null : $this->rowFor($crud, $resource, $model);
        } catch (RuntimeException) {
            return null;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function pageMeta(Paginator $page): array
    {
        return [
            'total'        => $page->total(),
            'per_page'     => $page->perPage(),
            'current_page' => $page->currentPage(),
            'last_page'    => $page->lastPage(),
            'from'         => $page->from(),
            'to'           => $page->to(),
        ];
    }

    // --- Interne : duplication ----------------------------------------------------------------------------------------------------------

    /**
     * Valeurs de remplacement des champs uniques pour la tentative $attempt.
     *
     * @return array<string, mixed>
     */
    private function copyOverrides(AdminResource $resource, Model $source, int $attempt): array
    {
        $overrides = [];

        foreach ($resource->getFields() as $field) {
            if ($field->hasRule('unique')) {
                $overrides[$field->name()] = $field->copyValue($source->getAttribute($field->name()), $attempt);
            }
        }

        return $overrides;
    }

    /**
     * Une des valeurs de remplacement est-elle déjà utilisée (corbeille comprise) ?
     *
     * @param array<string, mixed> $overrides
     */
    private function anyTaken(AdminResource $resource, CrudRules $rules, array $overrides): bool
    {
        foreach ($overrides as $name => $value) {
            foreach ($resource->field($name)?->getRules() ?? [] as $rule) {
                if (!is_string($rule) || ($rule !== 'unique' && !str_starts_with($rule, 'unique:'))) {
                    continue;
                }

                $column = explode(':', $rule, 2)[1] ?? '';

                if ($rules->isTaken($name, $value, null, $column !== '' ? $column : null)) {
                    return true;
                }
            }
        }

        return false;
    }

    // --- Interne : export ----------------------------------------------------------------------------------------------------------------------

    /**
     * Colonnes exportables (champ => en-tête) : clé primaire, champs déclarés (hors mot de passe),
     * date de création. $requested restreint et ordonne la sélection.
     *
     * @return array<string, string>
     */
    private function exportColumns(AdminResource $resource, CrudConfig $config, mixed $requested): array
    {
        $available = [$config->primaryKey() => 'ID'];

        foreach ($resource->getFields() as $field) {
            if (!$field->isPassword()) {
                $available[$field->name()] = $field->label();
            }
        }

        if ($config->usesTimestamps()) {
            $available[$config->createdAtColumn()] = 'Créé le';
        }

        $names = is_string($requested) ? explode(',', $requested) : (is_array($requested) ? $requested : []);
        $columns = [];

        foreach ($names as $name) {
            $name = trim((string) $name);

            if (isset($available[$name])) {
                $columns[$name] = $available[$name];
            }
        }

        return $columns === [] ? $available : $columns;
    }

    /**
     * Export lisible : libellés des select, « Oui » / « Non », libellés des relations.
     */
    private function applyLabelFormatters(CrudExporter $exporter, AdminResource $resource): void
    {
        foreach ($resource->getFields() as $field) {
            $name = $field->name();

            if ($field->type() === 'select') {
                $options = $field->options();
                $exporter->formatUsing($name, static fn(mixed $value): mixed => is_scalar($value) ? ($options[(string) $value] ?? $value) : $value);
            } elseif ($field->type() === 'boolean') {
                $exporter->formatUsing($name, static fn(mixed $value): mixed => $value === null ? null : (filter_var($value, FILTER_VALIDATE_BOOLEAN) ? 'Oui' : 'Non'));
            } elseif ($field->isRelation()) {
                $cache = [];
                $exporter->formatUsing($name, static function (mixed $value) use ($field, &$cache): mixed {
                    if (!is_scalar($value) || $value === '') {
                        return $value;
                    }

                    $key = (string) $value;

                    return $cache[$key] ??= ($field->relationLabels([$value])[$key] ?? $key);
                });
            }
        }
    }

    // --- Interne : identifiants / messages -------------------------------------------------------------------------------------------------------------

    /**
     * @param list<mixed> $ids
     * @return list<int|string>
     */
    private function keys(array $ids): array
    {
        $ids = array_values(array_unique(array_map(fn(mixed $id): int|string => $this->key($id), $ids)));

        if ($ids === []) {
            throw AdminException::badRequest('Aucune ligne sélectionnée.');
        }

        if (count($ids) > self::MAX_BULK) {
            throw AdminException::badRequest('Sélection limitée à ' . self::MAX_BULK . ' lignes.');
        }

        return $ids;
    }

    private function key(mixed $id): int|string
    {
        if (!is_scalar($id) || $id === '' || is_bool($id)) {
            throw AdminException::badRequest('Identifiant invalide.');
        }

        return ctype_digit((string) $id) ? (int) $id : (string) $id;
    }

    /**
     * Nombre d'enregistrements système parmi $ids (ignorés par les actions groupées).
     *
     * @param list<int|string> $ids
     */
    private function systemAmong(CrudService $crud, array $ids): int
    {
        $config = $crud->config();

        if (!$config->hasSystem()) {
            return 0;
        }

        $query = $config->newQuery();

        if ($config->usesSoftDeletes()) {
            $query->withTrashed();
        }

        $query->whereIn($config->primaryKey(), $ids);
        $config->onlySystem($query);

        return $query->count();
    }

    private function countMessage(int $affected, int $skipped): string
    {
        $message = "{$affected} ligne(s) traitée(s)";

        return $skipped > 0 ? "{$message}, {$skipped} enregistrement(s) système ignoré(s)." : "{$message}.";
    }

    /**
     * Exécute $operation en traduisant les erreurs techniques en AdminException
     * (le détail SQL n'est jamais renvoyé au client).
     *
     *  - CrudException « validation » : 422 avec les erreurs par champ ;
     *  - « conflict » (verrou optimiste) : 409 ; « system » : 403 ;
     *  - autre CrudException : 422 avec son message (message métier, sans détail technique).
     *
     * @template T
     * @param Closure(): T $operation
     * @return T
     */
    private function guard(Closure $operation, string $fallback): mixed
    {
        try {
            return $operation();
        } catch (AdminException $e) {
            throw $e;
        } catch (CrudException $e) {
            throw match (true) {
                $e->isSystem()     => AdminException::system(),
                $e->isConflict()   => AdminException::conflict(),
                $e->isValidation() => AdminException::validation($e->errors),
                default            => AdminException::validation([], $e->getMessage()),
            };
        } catch (RuntimeException) {
            throw AdminException::validation([], $fallback);
        }
    }
}
