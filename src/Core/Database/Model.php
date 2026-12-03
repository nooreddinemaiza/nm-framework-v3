<?php

declare(strict_types=1);

namespace Core\Database;

use ArrayAccess;
use Core\Database\Grammar\GrammarInterface;
use Core\Exceptions\Http\GateException;
use DateTimeImmutable;
use JsonSerializable;
use ReflectionClass;
use RuntimeException;

abstract class Model implements JsonSerializable, ArrayAccess
{
    protected static string $table = '';

    protected static string $primaryKey = 'id';

    /**
     * Active/désactive la gestion automatique de created_at / updated_at.
     */
    protected static bool $timestamps = true;

    /**
     * Active le soft delete : delete() renseigne deleted_at au lieu de
     * supprimer réellement la ligne.
     */
    protected static bool $softDeletes = false;

    /**
     * Format utilisé pour générer les timestamps automatiques.
     */
    protected static string $dateTimeFormat = 'Y-m-d H:i:s';

    public const CREATED_AT = 'created_at';
    public const UPDATED_AT = 'updated_at';
    public const DELETED_AT = 'deleted_at';

    /**
     * Liste des attributs à masquer lors de la sérialisation (toArray, json_encode, var_dump...).
     * Exemple : ['password', 'remember_token', 'api_secret'].
     *
     * @var list<string>
     */
    protected static array $hidden = [];

    /**
     * Connexion partagée par TOUS les modèles (via self::, pas static::), à configurer
     * une seule fois au bootstrap avec Model::setConnection().
     */
    private static ?Connection $connection = null;

    private static ?GrammarInterface $grammar = null;
    /** @var array<class-string<self>, array<string, \Closure>> */
    private static array $globalScopes = [];

    /** @var array<string, mixed> */
    protected array $attributes = [];

    protected bool $exists = false;

    /**
     * @param array<string, mixed> $attributes
     */
    public function __construct(array $attributes = [])
    {
        $this->attributes = $attributes;
    }

    public static function setConnection(Connection $connection, GrammarInterface $grammar): void
    {
        self::$connection = $connection;
        self::$grammar = $grammar;
    }

    /**
     * Run model queries against a temporary connection, restoring the prior
     * connection even when the operation fails.
     */
    public static function withConnection(
        Connection $connection,
        GrammarInterface $grammar,
        \Closure $callback,
    ): mixed {
        $previousConnection = self::$connection;
        $previousGrammar = self::$grammar;
        self::setConnection($connection, $grammar);

        try {
            return $callback();
        } finally {
            self::$connection = $previousConnection;
            self::$grammar = $previousGrammar;
        }
    }

    /**
     * Utile entre deux scénarios de test pour repartir d'un état propre.
     */
    public static function clearConnection(): void
    {
        self::$connection = null;
        self::$grammar = null;
    }

    /** @param \Closure(QueryBuilder): mixed $scope */
    public static function addGlobalScope(string $name, \Closure $scope): void
    {
        self::$globalScopes[static::class][$name] = $scope;
    }

    public static function removeGlobalScope(string $name): void
    {
        unset(self::$globalScopes[static::class][$name]);
    }

    public static function withoutGlobalScopes(): QueryBuilder
    {
        return static::newQueryBuilder(false);
    }

    public static function withGlobalScopes(): QueryBuilder
    {
        return static::newQueryBuilder();
    }

    public static function getTable(): string
    {
        if (static::$table !== '') {
            return static::$table;
        }

        $shortName = (new ReflectionClass(static::class))->getShortName();
        $snakeCase = strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', $shortName));

        return $snakeCase . 's';
    }

    public static function getPrimaryKey(): string
    {
        return static::$primaryKey;
    }

    /**
     * @return list<string>
     */
    public static function getHidden(): array
    {
        return static::$hidden;
    }

    public static function usesTimestamps(): bool
    {
        return static::$timestamps;
    }

    public static function usesSoftDeletes(): bool
    {
        return static::$softDeletes;
    }

    public static function where(string $column, string $operator, mixed $value): QueryBuilder
    {
        return static::newQueryBuilder()->where($column, $operator, $value);
    }

    /**
     * Point d'entrée fluide : User::query()->search(...)->sortBy(...)->paginate(...)
     */
    public static function query(): QueryBuilder
    {
        return static::newQueryBuilder();
    }

    public static function paginated(int $page = 1, int $perPage = 15): Paginator
    {
        return static::newQueryBuilder()->paginate($page, $perPage);
    }

    /**
     * Raccourci : User::search(['name', 'email'], $_GET['q'] ?? null)->paginate(...)
     *
     * @param string|list<string> $columns
     */
    public static function search(string|array $columns, ?string $term, string $mode = 'contains'): QueryBuilder
    {
        return static::newQueryBuilder()->search($columns, $term, $mode);
    }

    public static function table(?string $table = null): QueryBuilder
    {
        return static::newQueryBuilder()->table($table ?? static::getTable());
    }

    public static function find(int|string $id): ?static
    {
        /** @var static|null $model */
        $model = static::where(static::$primaryKey, '=', $id)->first();

        return $model;
    }

    /**
     * @return list<static>
     */
    public static function all(): array
    {
        /** @var list<static> $models */
        $models = static::newQueryBuilder()->get();

        return $models;
    }

    /**
     * @param array<string, mixed> $attributes
     */
    public static function create(array $attributes): static
    {
        $model = static::make($attributes);
        $model->save();

        return $model;
    }

    /**
     * @param array<string, mixed> $attributes
     */
    public static function make(array $attributes): static
    {
        $model = new static($attributes);

        return $model;
    }

    /**
     * Construit une instance déjà persistée à partir d'une ligne de résultat SQL.
     * Utilisée par QueryBuilder pour l'hydratation — ne pas appeler directement pour
     * créer un nouvel enregistrement (utiliser create() ou new static() + save()).
     *
     * @param array<string, mixed> $row
     */
    public static function newFromRow(array $row): static
    {
        $model = new static($row);
        $model->exists = true;

        return $model;
    }

    public function getAttribute(string $key, mixed $default = null): mixed
    {
        return $this->attributes[$key] ?? $default;
    }

    public function setAttribute(string $key, mixed $value): static
    {
        $this->attributes[$key] = $value;

        return $this;
    }

    /**
     * Attributs bruts, y compris les valeurs sensibles.
     * À utiliser uniquement en interne (ex. avant un save()), jamais pour un export ou un log.
     *
     * @return array<string, mixed>
     */
    public function getAttributes(): array
    {
        return $this->attributes;
    }

    public function getKey(): mixed
    {
        return $this->attributes[static::$primaryKey] ?? null;
    }

    public function exists(): bool
    {
        return $this->exists;
    }

    public function __get(string $name): mixed
    {
        return $this->getAttribute($name);
    }

    public function __set(string $name, mixed $value): void
    {
        $this->setAttribute($name, $value);
    }

    public function __isset(string $name): bool
    {
        return array_key_exists($name, $this->attributes);
    }

    /**
     * Insère (si nouveau) ou met à jour (si déjà persisté) la ligne correspondante.
     */
    public function save(): bool
    {
        if ($this->exists) {
            $key = $this->getKey();
            $attributes = $this->attributes;
            unset($attributes[static::$primaryKey]);

            if (static::$timestamps) {
                $attributes[static::UPDATED_AT] = static::freshTimestamp();
                $this->attributes[static::UPDATED_AT] = $attributes[static::UPDATED_AT];
            }

            static::newQueryBuilder()->where(static::$primaryKey, '=', $key)->update($attributes);

            return true;
        }

        if (static::$timestamps) {
            $now = static::freshTimestamp();

            if (!array_key_exists(static::CREATED_AT, $this->attributes)) {
                $this->attributes[static::CREATED_AT] = $now;
            }

            if (!array_key_exists(static::UPDATED_AT, $this->attributes)) {
                $this->attributes[static::UPDATED_AT] = $now;
            }
        }

        $id = static::newQueryBuilder()->insertGetId($this->attributes);

        $this->attributes[static::$primaryKey] = $id;
        $this->exists = true;

        return true;
    }

    /**
     * @param array<string, mixed> $attributes
     */
    public function update(array $attributes): bool
    {
        // \Core\Debug\Debug::pd($attributes);
        if (!$this->exists) {
            return false;
        }

        if (static::$timestamps && !array_key_exists(static::UPDATED_AT, $attributes)) {
            $attributes[static::UPDATED_AT] = static::freshTimestamp();
        }

        $key = $this->getKey();
        $updated = static::newQueryBuilder()->where(static::$primaryKey, '=', $key)->update($attributes);

        foreach ($attributes as $name => $value) {
            $this->attributes[$name] = $value;
        }

        return (bool) $updated;
    }

    /**
     * Supprime la ligne. Si le soft delete est activé, renseigne deleted_at
     * au lieu de supprimer réellement (sauf si deleted_at est déjà assigné).
     */
    public function delete(): bool
    {
        if (!$this->exists) {
            return false;
        }
        if (isset($this->is_system) && $this->is_system) throw new GateException("Vous n’êtes pas autorisé à supprimer cette ressource (ressource système).");
        if (static::$softDeletes) {
            if (!array_key_exists(static::DELETED_AT, $this->attributes) || $this->attributes[static::DELETED_AT] === null) {
                return $this->update([static::DELETED_AT => static::freshTimestamp()]);
            }

            return true;
        }

        static::newQueryBuilder()->where(static::$primaryKey, '=', $this->getKey())->delete();
        $this->exists = false;

        return true;
    }

    /**
     * Annule un soft delete en remettant deleted_at à null.
     */
    public function restore(): bool
    {
        if (!static::$softDeletes || !$this->exists) {
            return false;
        }

        $key = $this->getKey();
        $updated = static::newQueryBuilder()
            ->where(static::$primaryKey, '=', $key)
            ->update([static::DELETED_AT => null]);

        $this->attributes[static::DELETED_AT] = null;

        return (bool) $updated;
    }

    /**
     * Supprime réellement la ligne, même si le soft delete est activé.
     */
    public function forceDelete(): bool
    {
        if (!$this->exists) {
            return false;
        }
        if (isset($this->is_system) && $this->is_system) throw new GateException("Vous n’êtes pas autorisé à supprimer cette ressource (ressource système).");

        static::newQueryBuilder()
            ->where(static::$primaryKey, '=', $this->getKey())
            ->forceDelete();

        $this->exists = false;

        return true;
    }

    public function isTrashed(): bool
    {
        return static::$softDeletes && !empty($this->attributes[static::DELETED_AT]);
    }

    /**
     * Représentation "publique" du modèle : les attributs listés dans $hidden
     * sont retirés. C'est cette méthode qu'il faut utiliser pour tout export,
     * log, ou réponse API.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->filterHidden($this->attributes);
    }

    /**
     * Permet un accès explicite aux attributs sensibles quand c'est réellement
     * nécessaire (ex. vérification de mot de passe). À utiliser avec précaution.
     *
     * @return array<string, mixed>
     */
    public function toArrayWithHidden(): array
    {
        return $this->attributes;
    }

    /**
     * Sérialisation JSON (json_encode($model)) : applique le même filtrage que toArray().
     *
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /**
     * Contrôle ce qui apparaît dans var_dump($model), pour éviter de fuiter
     * des données sensibles dans les logs de debug ou les stack traces.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        $hiddenPresent = array_intersect(array_keys($this->attributes), static::$hidden) !== [];

        if (!$hiddenPresent) {
            return $this->filterHidden($this->attributes);
        }

        return $this->filterHidden($this->attributes) + [
            '_hidden' => '*** masqué ***',
        ];
    }
    /**
     * @param array<string, mixed> $attributes
     * @return array<string, mixed>
     */
    protected function filterHidden(array $attributes): array
    {
        if (static::$hidden === []) {
            return $attributes;
        }

        return array_diff_key($attributes, array_flip(static::$hidden));
    }

    protected static function freshTimestamp(): string
    {
        return (new DateTimeImmutable())->format(static::$dateTimeFormat);
    }

    private static function newQueryBuilder(bool $applyGlobalScopes = true): QueryBuilder
    {
        $builder = (new QueryBuilder(self::requireConnection(), self::requireGrammar()))->table(static::getTable());
        $builder->setModelClass(static::class);

        if ($applyGlobalScopes) {
            foreach (self::$globalScopes[static::class] ?? [] as $scope) {
                $scope($builder);
            }
        }

        // Sans cela, les lignes soft-deleted remontent dans all(), find(), les listes
        // paginées et les recherches (withTrashed()/onlyTrashed() n'avaient aucun effet).
        if (static::$softDeletes) {
            $builder->useSoftDeletes(static::DELETED_AT);
        }

        return $builder;
    }
    public function passed(string $type = 'd', int $number = 0, string $entry = 'created_at'): bool
    {
        if (empty($this->$entry) || $number < 0) {
            return false;
        }

        $time = new DateTimeImmutable($this->$entry);
        $now = new DateTimeImmutable();

        return match ($type) {
            's' => $time->modify("+{$number} seconds") <= $now,
            'i' => $time->modify("+{$number} minutes") <= $now,
            'h' => $time->modify("+{$number} hours") <= $now,
            'd' => $time->modify("+{$number} days") <= $now,
            'm' => $time->modify("+{$number} months") <= $now,
            'y' => $time->modify("+{$number} years") <= $now,
            default => false,
        };
    }
    public function created_at(string $type = 'd'): int
    {
        if (empty($this->created_at)) {
            return 0;
        }

        $createdAt = new DateTimeImmutable($this->created_at);
        $now = new DateTimeImmutable();

        $diff = $createdAt->diff($now);

        return match ($type) {
            's' => $now->getTimestamp() - $createdAt->getTimestamp(),
            'i' => intdiv(
                $now->getTimestamp() - $createdAt->getTimestamp(),
                60
            ),
            'h' => intdiv(
                $now->getTimestamp() - $createdAt->getTimestamp(),
                3600
            ),
            'd' => $diff->days,
            'm' => ($diff->y * 12) + $diff->m,
            'y' => $diff->y,
            default => 0,
        };
    }
    private static function requireConnection(): Connection
    {
        if (self::$connection === null) {
            throw new RuntimeException(
                'Aucune connexion configurée pour Model. Appelez Model::setConnection() avant utilisation.'
            );
        }

        return self::$connection;
    }

    private static function requireGrammar(): GrammarInterface
    {
        if (self::$grammar === null) {
            throw new RuntimeException(
                'Aucun grammar configuré pour Model. Appelez Model::setConnection() avant utilisation.'
            );
        }

        return self::$grammar;
    }
    /**
     * Implémentation de ArrayAccess
     */
    public function offsetExists(mixed $offset): bool
    {
        return array_key_exists($offset, $this->attributes);
    }

    public function offsetGet(mixed $offset): mixed
    {
        return $this->getAttribute($offset);
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        $this->setAttribute($offset, $value);
    }

    public function offsetUnset(mixed $offset): void
    {
        unset($this->attributes[$offset]);
    }
    public static function withTrashed(): QueryBuilder
    {
        return static::newQueryBuilder()->withTrashed();
    }

    public static function onlyTrashed(): QueryBuilder
    {
        return static::newQueryBuilder()->onlyTrashed();
    }

    public static function alreadyExists(int|string $value, string $field = 'id'): bool
    {
        return static::where($field, '=', $value)->exists();
    }
}
