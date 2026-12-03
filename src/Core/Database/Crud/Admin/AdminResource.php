<?php

declare(strict_types=1);

namespace Core\Database\Crud\Admin;

use Closure;
use Core\Database\Crud\CrudException;
use Core\Database\Crud\CrudService;
use Core\Database\Model;
use InvalidArgumentException;

/**
 * Déclare un modèle dans le panneau d'administration.
 *
 *   AdminResource::make('users', User::class)
 *       ->label('Utilisateur', 'Utilisateurs')
 *       ->fields(
 *           AdminField::text('name', 'Nom')->required(),
 *           AdminField::email('email', 'E-mail')->required()->onlyOnCreate(),
 *           AdminField::password('password', 'Mot de passe')->required(),
 *       )
 *       ->configure(fn (CrudService $crud) => $crud->defaultSort('-created_at'))
 *       ->audit()                                  // journal d'audit + onglet « Historique »
 *       ->enable('purge', 'seed', 'import');
 *
 * Configuration CRUD déduite automatiquement des champs (AdminService) :
 *  fillable = champs, exclude = champs password, required = champs obligatoires,
 *  rules = règles déclaratives des champs (AdminField::rules() / unique()),
 *  searchable = champs texte, sortable / filterable = champs listés + clé primaire.
 *  configure() s'ajoute ensuite à ces valeurs (scopes nommés, hooks, systemField()...).
 *
 * Actions : list, show, create, update, delete, restore, forceDelete, stats (activées par défaut),
 * duplicate, toggle, adjust, bulkUpdate, export, history (activées par défaut, utiles selon les
 * champs et l'audit), purge, seed, import (à activer explicitement : destructives ou en écriture massive).
 *
 * Enregistrements système (colonne is_system, voir CrudConfig::systemField()) : lecture seule dans
 * le panneau, sans configuration ici — détectés automatiquement quand la colonne existe.
 *
 * Verrou optimiste : actif par défaut quand le modèle a des timestamps (désactivable avec
 * optimisticLock(false)) ; le formulaire doit renvoyer « _version » avec les données.
 *
 * Permissions : « {slug}.{action} » par défaut (ex. users.list, users.force_delete, users.bulk_update),
 * remplaçables via permissions().
 */
final class AdminResource
{
    
    public const ACTIONS = [
        'list', 'show', 'create', 'update', 'delete', 'restore', 'forceDelete', 'stats',
        'duplicate', 'toggle', 'adjust', 'bulkUpdate', 'export', 'history',
        'purge', 'seed', 'import',
        'findReplace', 'merge', 'revert',       
    ];
    private ?Closure $merge = null;  
    /** purge, seed et import sont destructifs / bruyants : à activer explicitement. */
    private const DEFAULT_ENABLED = [
        'list', 'show', 'create', 'update', 'delete', 'restore', 'forceDelete', 'stats',
        'duplicate', 'toggle', 'adjust', 'bulkUpdate', 'export', 'history',
    ];

    private string $singular;

    private string $plural;

    /** @var list<AdminField> */
    private array $fields = [];

    /** @var list<string> */
    private array $enabled = self::DEFAULT_ENABLED;

    /** @var array<string, string> */
    private array $permissions = [];

    private ?Closure $configure = null;

    private ?string $titleField = null;

    private int $seedLimit = 200;

    private bool $audit = false;

    private bool $optimisticLock = true;

    private int $exportLimit = 50000;

    private int $importLimit = 1000;

    /**
     * @param class-string<Model> $model
     */
    private function __construct(private readonly string $slug, private readonly string $model)
    {
        $this->singular = $this->plural = ucfirst($slug);
    }

    /**
     * Fusion : rattache les données liées avant la suppression des doublons.
     * Exécuté dans la transaction de la fusion.
     *
     *   ->mergeUsing(function (CrudService $crud, Model $target, array $sources): void {
     *       $ids = array_map(fn (Model $m) => $m->getKey(), $sources);
     *       Post::query()->whereIn('user_id', $ids)->update(['user_id' => $target->getKey()]);
     *   })
     *
     * @param Closure(CrudService, Model, list<Model>): mixed $merge
     */
    public function mergeUsing(Closure $merge): self
    {
        $this->merge = $merge;

        return $this;
    }

    public function mergeCallback(): ?Closure
    {
        return $this->merge;
    }
    /**
     * @param class-string<Model> $model
     */
    public static function make(string $slug, string $model): self
    {
        if (!preg_match('/^[a-z][a-z0-9_-]*$/', $slug)) {
            throw new InvalidArgumentException("Identifiant de ressource invalide : {$slug} (minuscules, chiffres, - et _).");
        }

        if (!is_subclass_of($model, Model::class)) {
            throw CrudException::invalidModel($model);
        }

        return new self($slug, $model);
    }

    // --- Déclaration fluide --------------------------------------------------------------------------

    public function label(string $singular, ?string $plural = null): self
    {
        $this->singular = $singular;
        $this->plural = $plural ?? $singular;

        return $this;
    }

    public function fields(AdminField ...$fields): self
    {
        foreach ($fields as $field) {
            $this->fields[] = $field;
        }

        return $this;
    }

    /**
     * Ajustements CRUD supplémentaires (hooks, tri par défaut, pagination...).
     *
     * @param Closure(CrudService): mixed $configure
     */
    public function configure(Closure $configure): self
    {
        $this->configure = $configure;

        return $this;
    }

    public function enable(string ...$actions): self
    {
        $this->enabled = array_values(array_unique([...$this->enabled, ...$this->validated($actions)]));

        return $this;
    }

    public function disable(string ...$actions): self
    {
        $this->enabled = array_values(array_diff($this->enabled, $this->validated($actions)));

        return $this;
    }

    /**
     * @param array<string, string> $permissions action => nom de permission
     */
    public function permissions(array $permissions): self
    {
        $this->validated(array_keys($permissions));
        $this->permissions = [...$this->permissions, ...$permissions];

        return $this;
    }

    /** Champ utilisé comme libellé d'une ligne (messages de confirmation). */
    public function titleField(string $field): self
    {
        $this->titleField = $field;

        return $this;
    }

    /** Nombre maximal de lignes générées par un seed depuis l'interface. */
    public function seedLimit(int $limit): self
    {
        $this->seedLimit = max(1, $limit);

        return $this;
    }

    /**
     * Active le journal d'audit (CrudAudit) pour cette ressource : l'historique par enregistrement
     * devient consultable (action « history »). La table s'installe avec CrudAudit::install().
     */
    public function audit(bool $audit = true): self
    {
        $this->audit = $audit;

        return $this;
    }

    /**
     * Verrou optimiste sur updated_at (actif par défaut si le modèle a des timestamps) :
     * une mise à jour dont « _version » ne correspond plus est refusée (409).
     */
    public function optimisticLock(bool $lock = true): self
    {
        $this->optimisticLock = $lock;

        return $this;
    }

    /** Nombre maximal de lignes d'un export. */
    public function exportLimit(int $limit): self
    {
        $this->exportLimit = max(1, $limit);

        return $this;
    }

    /** Nombre maximal de lignes d'un fichier d'import. */
    public function importLimit(int $limit): self
    {
        $this->importLimit = max(1, $limit);

        return $this;
    }

    // --- Lecture --------------------------------------------------------------------------------------------

    public function slug(): string
    {
        return $this->slug;
    }

    /**
     * @return class-string<Model>
     */
    public function model(): string
    {
        return $this->model;
    }

    public function singular(): string
    {
        return $this->singular;
    }

    public function plural(): string
    {
        return $this->plural;
    }

    /**
     * @return list<AdminField>
     */
    public function getFields(): array
    {
        return $this->fields;
    }

    public function field(string $name): ?AdminField
    {
        foreach ($this->fields as $field) {
            if ($field->name() === $name) {
                return $field;
            }
        }

        return null;
    }

    public function isEnabled(string $action): bool
    {
        return in_array($action, $this->enabled, true);
    }

    public function permissionFor(string $action): string
    {
        return $this->permissions[$action]
            ?? $this->slug . '.' . strtolower((string) preg_replace('/[A-Z]/', '_$0', $action));
    }

    public function configureCallback(): ?Closure
    {
        return $this->configure;
    }

    public function getSeedLimit(): int
    {
        return $this->seedLimit;
    }

    public function isAudited(): bool
    {
        return $this->audit;
    }

    public function usesOptimisticLock(): bool
    {
        return $this->optimisticLock;
    }

    public function getExportLimit(): int
    {
        return $this->exportLimit;
    }

    public function getImportLimit(): int
    {
        return $this->importLimit;
    }

    /**
     * Libellé d'une ligne : champ choisi, sinon premier champ texte / e-mail, sinon clé primaire.
     */
    public function getTitleField(string $primaryKey): string
    {
        if ($this->titleField !== null) {
            return $this->titleField;
        }

        foreach ($this->fields as $field) {
            if (in_array($field->type(), ['text', 'email'], true)) {
                return $field->name();
            }
        }

        return $primaryKey;
    }

    // --- Interne ------------------------------------------------------------------------------------------------

    /**
     * @param list<string|int> $actions
     * @return list<string>
     */
    private function validated(array $actions): array
    {
        foreach ($actions as $action) {
            if (!in_array($action, self::ACTIONS, true)) {
                throw new InvalidArgumentException(
                    "Action inconnue : {$action} (attendues : " . implode(', ', self::ACTIONS) . ').'
                );
            }
        }

        return array_map('strval', $actions);
    }
}
