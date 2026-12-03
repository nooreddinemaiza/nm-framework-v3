<?php

declare(strict_types=1);

namespace Core\Database\Crud\Admin;

use Closure;
use Core\Database\Crud\CrudException;
use Core\Database\Model;
use Core\Database\QueryBuilder;
use DateTimeImmutable;
use Throwable;

/**
 * Champ d'une ressource d'administration : décrit l'input du formulaire,
 * la colonne de liste, la validation et le casting avant écriture.
 *
 *   AdminField::text('name', 'Nom')->required()->maxLength(120)
 *   AdminField::email('email', 'E-mail')->required()->onlyOnCreate()
 *   AdminField::password('password', 'Mot de passe')->required()
 *   AdminField::select('role', 'Rôle', ['admin' => 'Administrateur', 'user' => 'Utilisateur'])
 *   AdminField::boolean('active', 'Actif')
 *   AdminField::relation('group_id', 'Groupe', Group::class, 'name')->required()
 *   AdminField::text('slug', 'Slug')->rules('alpha_dash', 'min:3')->unique()
 *
 * rules() accepte les règles déclaratives de CrudRules (unique, min, max, in, regex...) ;
 * elles sont exécutées sur la valeur SAISIE (avant casting / hash) et leurs messages
 * ressortent par champ dans le formulaire.
 */
final class AdminField
{
    private bool $required = false;

    private bool $onlyOnCreate = false;

    private ?bool $listed = null;

    private ?int $maxLength = null;

    private int|float|null $min = null;

    private int|float|null $max = null;

    private ?string $hint = null;

    private ?string $placeholder = null;

    private mixed $default = null;

    private ?Closure $transform = null;

    /** @var list<string|Closure> */
    private array $rules = [];

    private int $adjustStep = 0;

    private bool $toggleable = true;

    private ?Closure $copy = null;

    /** @var class-string<Model>|null */
    private ?string $relatedModel = null;

    private ?string $labelColumn = null;

    private ?string $valueColumn = null;

    /** @var list<string> */
    private array $searchColumns = [];

    private ?Closure $restrict = null;

    /**
     * @param array<string|int, string> $options valeur => libellé (select)
     */
    private function __construct(
        private readonly string $name,
        private readonly string $label,
        private readonly string $type,
        private readonly array $options = [],
    ) {
    }

    // --- Fabriques ------------------------------------------------------------------------------

    public static function text(string $name, string $label): self
    {
        return new self($name, $label, 'text');
    }

    public static function textarea(string $name, string $label): self
    {
        return new self($name, $label, 'textarea');
    }

    public static function email(string $name, string $label): self
    {
        return new self($name, $label, 'email');
    }

    /** Hash par défaut : password_hash(). Une valeur vide à la mise à jour laisse le mot de passe inchangé. */
    public static function password(string $name, string $label): self
    {
        $field = new self($name, $label, 'password');
        $field->transform = static fn (mixed $value): string => password_hash((string) $value, PASSWORD_DEFAULT);

        return $field;
    }

    public static function number(string $name, string $label): self
    {
        return new self($name, $label, 'number');
    }

    public static function decimal(string $name, string $label): self
    {
        return new self($name, $label, 'decimal');
    }

    public static function boolean(string $name, string $label): self
    {
        return new self($name, $label, 'boolean');
    }

    public static function date(string $name, string $label): self
    {
        return new self($name, $label, 'date');
    }

    public static function datetime(string $name, string $label): self
    {
        return new self($name, $label, 'datetime');
    }

    /**
     * @param array<string|int, string> $options valeur => libellé
     */
    public static function select(string $name, string $label, array $options): self
    {
        return new self($name, $label, 'select', $options);
    }

    public static function json(string $name, string $label): self
    {
        return new self($name, $label, 'json');
    }

    /**
     * Clé étrangère : select alimenté par une autre table, avec recherche à distance
     * (le formulaire interroge le serveur au fil de la saisie, rien n'est préchargé).
     *
     *   AdminField::relation('group_id', 'Groupe', Group::class, 'name')
     *
     * La valeur doit exister dans la table liée (contrôle à la validation). Dans la
     * liste, le libellé (et non l'identifiant) est affiché.
     *
     * @param class-string<Model> $model Modèle lié.
     * @param string $labelColumn Colonne affichée.
     * @param string|null $valueColumn Colonne référencée (clé primaire du modèle lié par défaut).
     */
    public static function relation(string $name, string $label, string $model, string $labelColumn, ?string $valueColumn = null): self
    {
        if (!is_subclass_of($model, Model::class)) {
            throw CrudException::invalidModel($model);
        }

        foreach (array_filter([$labelColumn, $valueColumn]) as $column) {
            if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', (string) $column) !== 1) {
                throw new \InvalidArgumentException("Nom de colonne invalide pour la relation « {$name} » : {$column}.");
            }
        }

        $field = new self($name, $label, 'relation');
        $field->relatedModel = $model;
        $field->labelColumn = $labelColumn;
        $field->valueColumn = $valueColumn;

        return $field;
    }

    // --- Options fluides -----------------------------------------------------------------------------

    public function required(bool $required = true): self
    {
        $this->required = $required;

        return $this;
    }

    /** Éditable à la création uniquement (ex. e-mail, slug). */
    public function onlyOnCreate(bool $only = true): self
    {
        $this->onlyOnCreate = $only;

        return $this;
    }

    /** Affiche (ou non) le champ comme colonne de la liste. Par défaut : oui, sauf textarea / password / json. */
    public function listed(bool $listed = true): self
    {
        $this->listed = $listed;

        return $this;
    }

    public function maxLength(int $length): self
    {
        $this->maxLength = max(1, $length);

        return $this;
    }

    public function min(int|float $min): self
    {
        $this->min = $min;

        return $this;
    }

    public function max(int|float $max): self
    {
        $this->max = $max;

        return $this;
    }

    public function hint(string $hint): self
    {
        $this->hint = $hint;

        return $this;
    }

    public function placeholder(string $placeholder): self
    {
        $this->placeholder = $placeholder;

        return $this;
    }

    /**
     * Règles de validation déclaratives (voir CrudRules) :
     *   ->rules('min:3', 'regex:/^[a-z]+$/', 'unique', fn ($v, $data) => $v === 'x' ? 'Interdit.' : null)
     */
    public function rules(string|Closure ...$rules): self
    {
        foreach ($rules as $rule) {
            if ($rule instanceof Closure || !in_array($rule, $this->rules, true)) {
                $this->rules[] = $rule;
            }
        }

        return $this;
    }

    /** Raccourci de rules('unique') : valeur unique dans la table (corbeille comprise). */
    public function unique(): self
    {
        return $this->rules('unique');
    }

    /** Champ numérique ajustable en un clic (+ / −) depuis la liste (CrudService::increment). */
    public function adjustable(int $step = 1): self
    {
        $this->adjustStep = max(1, $step);

        return $this;
    }

    /** Booléen : interrupteur en un clic dans la liste (true par défaut ; false = lecture seule). */
    public function toggleable(bool $toggleable = true): self
    {
        $this->toggleable = $toggleable;

        return $this;
    }

    /**
     * Valeur de ce champ dans une COPIE (action « Dupliquer »). Appelée pour les champs
     * à règle unique : fn (mixed $valeur, int $tentative): mixed.
     *
     * @param Closure(mixed, int): mixed $copy
     */
    public function copyUsing(Closure $copy): self
    {
        $this->copy = $copy;

        return $this;
    }

    /**
     * Relation : colonnes interrogées par la recherche à distance (libellé par défaut).
     */
    public function searchColumns(string ...$columns): self
    {
        $this->searchColumns = array_values($columns);

        return $this;
    }

    /**
     * Relation : restreint les choix proposés ET acceptés.
     *
     *   ->restrict(fn (QueryBuilder $q) => $q->where('active', '=', 1))
     *
     * @param Closure(QueryBuilder): mixed $restrict
     */
    public function restrict(Closure $restrict): self
    {
        $this->restrict = $restrict;

        return $this;
    }

    /** Valeur initiale proposée dans le formulaire de création. */
    public function default(mixed $default): self
    {
        $this->default = $default;

        return $this;
    }

    /**
     * Transformation appliquée APRÈS validation, juste avant l'écriture
     * (hash, normalisation...). Remplace celle par défaut.
     *
     * @param Closure(mixed): mixed $transform
     */
    public function transform(Closure $transform): self
    {
        $this->transform = $transform;

        return $this;
    }

    // --- Lecture ---------------------------------------------------------------------------------------------

    public function name(): string
    {
        return $this->name;
    }

    public function label(): string
    {
        return $this->label;
    }

    public function type(): string
    {
        return $this->type;
    }

    public function isRequired(): bool
    {
        return $this->required;
    }

    public function isOnlyOnCreate(): bool
    {
        return $this->onlyOnCreate;
    }

    public function isListed(): bool
    {
        return $this->listed ?? !in_array($this->type, ['textarea', 'password', 'json'], true);
    }

    public function isPassword(): bool
    {
        return $this->type === 'password';
    }

    public function isRelation(): bool
    {
        return $this->type === 'relation';
    }

    /**
     * @return list<string|Closure>
     */
    public function getRules(): array
    {
        return $this->rules;
    }

    public function hasRule(string $name): bool
    {
        foreach ($this->rules as $rule) {
            if (is_string($rule) && explode(':', $rule, 2)[0] === $name) {
                return true;
            }
        }

        return false;
    }

    public function isAdjustable(): bool
    {
        return $this->type === 'number' && $this->adjustStep > 0;
    }

    public function adjustStep(): int
    {
        return $this->adjustStep;
    }

    public function isToggleable(): bool
    {
        return $this->type === 'boolean' && $this->toggleable;
    }

    /**
     * Valeur proposée pour une copie : $attempt = 1, 2, 3... jusqu'à obtenir une valeur libre.
     */
    public function copyValue(mixed $value, int $attempt = 1): mixed
    {
        if ($this->copy !== null) {
            return ($this->copy)($value, $attempt);
        }

        if (!is_string($value) || $value === '') {
            return $value;
        }

        $word = $attempt <= 1 ? 'copie' : 'copie' . $attempt;

        if ($this->type === 'email') {
            return preg_replace('/^([^@]+)(@.+)$/', '$1+' . $word . '$2', $value) ?? $value;
        }

        $suffix = $this->hasRule('alpha_dash') ? '-' . $word : ' (' . $word . ')';

        if ($this->maxLength !== null) {
            $value = mb_substr($value, 0, max(1, $this->maxLength - mb_strlen($suffix)));
        }

        return $value . $suffix;
    }

    // --- Relation --------------------------------------------------------------------------------------------

    public function labelColumn(): ?string
    {
        return $this->labelColumn;
    }

    /**
     * Colonne du modèle lié référencée par la clé étrangère.
     */
    public function valueColumn(): string
    {
        if ($this->relatedModel === null) {
            return 'id';
        }

        $model = $this->relatedModel;

        return $this->valueColumn ?? $model::getPrimaryKey();
    }

    /**
     * Choix proposés par la recherche à distance (au plus $limit).
     *
     * @return list<array{value: string, label: string}>
     */
    public function relationOptions(string $search = '', int $limit = 20): array
    {
        if (!$this->isRelation()) {
            return [];
        }

        $query = $this->relationQuery();
        $search = trim($search);

        if ($search !== '') {
            $query->search($this->searchColumns !== [] ? $this->searchColumns : [(string) $this->labelColumn], $search, 'contains');
        }

        $options = [];

        foreach ($query->orderBy((string) $this->labelColumn, 'ASC')->limit(max(1, min($limit, 50)))->get() as $model) {
            if ($model instanceof Model) {
                $options[] = [
                    'value' => (string) $model->getAttribute($this->valueColumn()),
                    'label' => (string) $model->getAttribute((string) $this->labelColumn),
                ];
            }
        }

        return $options;
    }

    /**
     * Libellés d'une liste de valeurs (affichage des lignes d'une page, une seule requête).
     *
     * @param list<int|string> $values
     * @return array<string, string> valeur => libellé
     */
    public function relationLabels(array $values): array
    {
        $values = array_values(array_unique(array_filter($values, static fn (mixed $v): bool => $v !== null && $v !== '')));

        if (!$this->isRelation() || $values === []) {
            return [];
        }

        $labels = [];

        foreach ($this->relationQueryUnrestricted()->whereIn($this->valueColumn(), $values)->get() as $model) {
            if ($model instanceof Model) {
                $labels[(string) $model->getAttribute($this->valueColumn())] = (string) $model->getAttribute((string) $this->labelColumn);
            }
        }

        return $labels;
    }

    /**
     * Types de champs adaptés à une recherche texte.
     */
    public function isSearchable(): bool
    {
        return in_array($this->type, ['text', 'textarea', 'email'], true);
    }

    /**
     * @return array<string|int, string>
     */
    public function options(): array
    {
        return $this->options;
    }

    // --- Validation & casting ------------------------------------------------------------------------------------

    /**
     * @return string|null Message d'erreur, ou null si la valeur est valide.
     */
    public function validate(mixed $value): ?string
    {
        if ($this->isBlank($value)) {
            return $this->required && $this->type !== 'boolean' ? 'Ce champ est obligatoire.' : null;
        }

        if (is_array($value) && $this->type !== 'json') {
            return 'Valeur invalide.';
        }

        switch ($this->type) {
            case 'text':
            case 'textarea':
            case 'password':
                if ($this->maxLength !== null && mb_strlen((string) $value) > $this->maxLength) {
                    return "Maximum {$this->maxLength} caractères.";
                }
                break;
            case 'email':
                if (filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
                    return 'Adresse e-mail invalide.';
                }

                if ($this->maxLength !== null && mb_strlen((string) $value) > $this->maxLength) {
                    return "Maximum {$this->maxLength} caractères.";
                }
                break;
            case 'number':
                if (filter_var($value, FILTER_VALIDATE_INT) === false) {
                    return 'Nombre entier attendu.';
                }
                break;
            case 'decimal':
                if (!is_numeric($value)) {
                    return 'Nombre attendu.';
                }
                break;
            case 'select':
                if (!in_array((string) $value, array_map('strval', array_keys($this->options)), true)) {
                    return 'Choix invalide.';
                }
                break;
            case 'date':
            case 'datetime':
                if ($this->parseDate($value) === null) {
                    return 'Date invalide.';
                }
                break;
            case 'relation':
                if (!is_scalar($value) || is_bool($value)) {
                    return 'Valeur invalide.';
                }

                if (!$this->relationQuery()->where($this->valueColumn(), '=', $value)->exists()) {
                    return 'Élément introuvable.';
                }
                break;
            case 'json':
                if (!is_array($value)) {
                    json_decode((string) $value);

                    if (json_last_error() !== JSON_ERROR_NONE) {
                        return 'JSON invalide.';
                    }
                }
                break;
        }

        if (in_array($this->type, ['number', 'decimal'], true)) {
            if ($this->min !== null && (float) $value < $this->min) {
                return "Minimum {$this->min}.";
            }

            if ($this->max !== null && (float) $value > $this->max) {
                return "Maximum {$this->max}.";
            }
        }

        return null;
    }

    /**
     * Convertit une valeur DÉJÀ validée vers sa forme de stockage.
     */
    public function cast(mixed $value): mixed
    {
        if ($this->type === 'boolean') {
            return filter_var($value, FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
        }

        if ($this->isBlank($value)) {
            return in_array($this->type, ['text', 'textarea', 'password', 'email'], true) ? '' : null;
        }

        $cast = match ($this->type) {
            'number'   => (int) $value,
            'decimal'  => (float) $value,
            'date'     => $this->parseDate($value)?->format('Y-m-d'),
            'datetime' => $this->parseDate($value)?->format('Y-m-d H:i:s'),
            'json'     => is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : (string) $value,
            'select'   => (string) $value,
            'relation' => ctype_digit((string) $value) ? (int) $value : (string) $value,
            default    => (string) $value,
        };

        return $this->transform !== null ? ($this->transform)($cast) : $cast;
    }

    /**
     * Description transmise au JavaScript (formulaire et colonnes).
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $options = [];

        foreach ($this->options as $value => $label) {
            $options[] = ['value' => (string) $value, 'label' => $label];
        }

        return [
            'name'           => $this->name,
            'label'          => $this->label,
            'type'           => $this->type,
            'required'       => $this->required,
            'only_on_create' => $this->onlyOnCreate,
            'listed'         => $this->isListed(),
            'max_length'     => $this->maxLength,
            'min'            => $this->min,
            'max'            => $this->max,
            'hint'           => $this->hint,
            'placeholder'    => $this->placeholder,
            'default'        => $this->default,
            'options'        => $options,
            'adjust_step'    => $this->isAdjustable() ? $this->adjustStep : null,
            'toggleable'     => $this->isToggleable(),
        ];
    }

    // --- Interne ---------------------------------------------------------------------------------------------------------

    /**
     * Requête sur le modèle lié, avec la restriction éventuelle (choix proposés ET acceptés).
     */
    private function relationQuery(): QueryBuilder
    {
        $query = $this->relationQueryUnrestricted();

        if ($this->restrict !== null) {
            ($this->restrict)($query);
        }

        return $query;
    }

    /**
     * Sans restriction : sert à AFFICHER le libellé d'une valeur déjà enregistrée,
     * même si elle ne fait plus partie des choix proposés.
     */
    private function relationQueryUnrestricted(): QueryBuilder
    {
        $model = (string) $this->relatedModel;

        return $model::query();
    }

    private function isBlank(mixed $value): bool
    {
        return $value === null || (is_string($value) && trim($value) === '');
    }

    private function parseDate(mixed $value): ?DateTimeImmutable
    {
        try {
            return new DateTimeImmutable((string) $value);
        } catch (Throwable) {
            return null;
        }
    }
}
