<?php

declare(strict_types=1);

namespace Core\Database\Schema;

final class Blueprint
{
    /** @var list<ColumnDefinition> */
    private array $columns = [];

    /** @var list<array{columns: list<string>, name: string, where?: string}> */
    private array $uniqueConstraints = [];

    /** @var list<array{columns: list<string>, name: string, where?: string}> */
    private array $indexes = [];

    /** @var list<ForeignKeyDefinition> */
    private array $foreignKeys = [];
    /** @var list<array{name: string, expression: string}> */
    private array $checks = [];

    public function __construct(private readonly string $table) {}

    public function id(string $name = 'id'): ColumnDefinition
    {
        return $this->addColumn($name, 'integer', primary: true, autoIncrement: true);
    }

    public function string(string $name, int $length = 255): ColumnDefinition
    {
        return $this->addColumn($name, "varchar({$length})");
    }

    /**
     * Chaîne de longueur fixe (contrairement à string()/VARCHAR qui est de
     * longueur variable). Utile pour des codes de taille constante (ex : code
     * pays ISO à 2 caractères).
     */
    public function char(string $name, int $length = 255): ColumnDefinition
    {
        return $this->addColumn($name, "char({$length})");
    }

    public function integer(string $name): ColumnDefinition
    {
        return $this->addColumn($name, 'integer');
    }

    /**
     * Entier 64 bits, utile pour les clés étrangères vers un id auto-incrémenté (BIGINT côté MySQL).
     */
    public function bigInteger(string $name): ColumnDefinition
    {
        return $this->addColumn($name, 'bigint');
    }

    /** Petit entier (1 octet côté MySQL/SQLite), pratique pour des flags/compteurs bornés. */
    public function tinyInteger(string $name): ColumnDefinition
    {
        return $this->addColumn($name, 'tinyint');
    }

    /** Entier sur 2 octets, intermédiaire entre tinyInteger et integer. */
    public function smallInteger(string $name): ColumnDefinition
    {
        return $this->addColumn($name, 'smallint');
    }

    /** Raccourci pour integer()->unsigned(), pratique pour des compteurs ne devant jamais être négatifs. */
    public function unsignedInteger(string $name): ColumnDefinition
    {
        return $this->integer($name)->unsigned();
    }

    /** Raccourci pour bigInteger()->unsigned(). */
    public function unsignedBigInteger(string $name): ColumnDefinition
    {
        return $this->bigInteger($name)->unsigned();
    }

    /**
     * Nombre à virgule fixe (ex : montants monétaires), stocké sans perte de
     * précision contrairement à float()/double(). $precision est le nombre
     * total de chiffres, $scale le nombre de décimales.
     */
    public function decimal(string $name, int $precision = 8, int $scale = 2): ColumnDefinition
    {
        return $this->addColumn($name, "decimal({$precision},{$scale})");
    }

    /** Nombre à virgule flottante simple précision. Préférer decimal() pour des montants. */
    public function float(string $name): ColumnDefinition
    {
        return $this->addColumn($name, 'float');
    }

    /** Nombre à virgule flottante double précision. Préférer decimal() pour des montants. */
    public function double(string $name): ColumnDefinition
    {
        return $this->addColumn($name, 'double');
    }

    public function boolean(string $name): ColumnDefinition
    {
        return $this->addColumn($name, 'boolean');
    }

    public function text(string $name): ColumnDefinition
    {
        return $this->addColumn($name, 'text');
    }

    public function mediumText(string $name): ColumnDefinition
    {
        return $this->addColumn($name, 'mediumtext');
    }

    /**
     * Colonne JSON native quand le moteur la supporte (MySQL/PostgreSQL) ;
     * stockée en simple texte sinon (SQLite ne dispose pas de type JSON
     * dédié mais accepte n'importe quelle donnée dans une colonne, quel que
     * soit le type déclaré).
     */
    public function json(string $name): ColumnDefinition
    {
        return $this->addColumn($name, 'json');
    }

    /**
     * Liste de choix fermée (ex : rôle d'un utilisateur : admin, moderator,
     * member...). Compilée en ENUM natif sous MySQL, et en
     * VARCHAR + CHECK (colonne IN (...)) sous PostgreSQL/SQLite pour un
     * comportement équivalent sans type natif portable.
     *
     * Exemple :
     *   $table->enum('role', ['admin', 'moderator', 'member'])->default('member');
     *
     * @param list<string> $values
     */
    public function enum(string $name, array $values): ColumnDefinition
    {
        return $this->addColumn($name, 'enum')->enumValues($values);
    }

    public function date(string $name): ColumnDefinition
    {
        return $this->addColumn($name, 'date');
    }

    public function time(string $name): ColumnDefinition
    {
        return $this->addColumn($name, 'time');
    }

    public function timestamp(string $name): ColumnDefinition
    {
        return $this->addColumn($name, 'timestamp');
    }

    /**
     * Horodatage précis sans les particularités MySQL de TIMESTAMP (bornes 1970-2038,
     * mise à jour automatique implicite) : utile pour des dates métier comme
     * "dernière connexion" ou "expire à".
     */
    public function dateTime(string $name): ColumnDefinition
    {
        return $this->addColumn($name, 'datetime');
    }

    /**
     * Identifiant UUID (36 caractères, format standard avec tirets), stocké en
     * CHAR(36) pour rester portable entre moteurs plutôt que d'utiliser le
     * type UUID natif de PostgreSQL (non disponible ailleurs).
     */
    public function uuid(string $name): ColumnDefinition
    {
        return $this->addColumn($name, 'char(36)');
    }

    /**
     * Colonne dédiée aux adresses IP (v4 ou v6) : varchar(45) couvre IPv6 complet.
     */
    public function ipAddress(string $name): ColumnDefinition
    {
        return $this->addColumn($name, 'varchar(45)');
    }

    /**
     * Raccourci pour une clé étrangère entière non signée, nommée classiquement `xxx_id`.
     * Ne crée QUE la colonne, sans contrainte d'intégrité référentielle : pour
     * ça, combiner avec foreign() ou utiliser directement foreignIdFor().
     * Signée : ->unsigned(false) sur la valeur retournée si nécessaire.
     */
    public function foreignId(string $name): ColumnDefinition
    {
        return $this->addColumn($name, 'bigint')->unsigned();
    }

    /**
     * Raccourci qui crée la colonne de clé étrangère ET la contrainte
     * REFERENCES en un seul appel :
     *
     *   $table->foreignIdFor('user_id', referencesTable: 'users');
     *   // équivalent à :
     *   $table->foreignId('user_id');
     *   $table->foreign('user_id')->references('id')->on('users');
     *
     * Retourne la ColumnDefinition pour pouvoir chaîner ->nullable(),
     * ->unsigned(false), etc. Pour personnaliser ON DELETE/ON UPDATE,
     * utiliser foreignId() + foreign() séparément afin de garder la main sur
     * l'objet ForeignKeyDefinition.
     */
    public function foreignIdFor(string $name, string $referencesTable, string $referencesColumn = 'id'): ColumnDefinition
    {
        $column = $this->foreignId($name);

        $this->foreign($name)->references($referencesColumn)->on($referencesTable);

        return $column;
    }

    /**
     * Déclare une contrainte FOREIGN KEY explicite sur une colonne déjà
     * existante dans le blueprint (typiquement créée via foreignId() ou
     * integer()). Retourne un ForeignKeyDefinition à configurer :
     *
     *   $table->foreign('author_id')->references('id')->on('users')->cascadeOnDelete();
     */
    public function foreign(string $column): ForeignKeyDefinition
    {
        $foreignKey = new ForeignKeyDefinition($column);
        $this->foreignKeys[] = $foreignKey;

        return $foreignKey;
    }

    /**
     * Ajoute created_at et updated_at, tous deux nullable (remplis applicativement).
     */
    public function timestamps(): void
    {
        // $now = date('Y-m-d H:i:s');
        $this->timestamp('created_at')->useCurrent();
        $this->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();
        $this->timestamp('deleted_at')->nullable();
    }

    /**
     * Ajoute une colonne deleted_at nullable pour implémenter un soft delete
     * (l'enregistrement n'est pas réellement supprimé, seulement marqué).
     */
    public function softDeletes(string $name = 'deleted_at'): ColumnDefinition
    {
        return $this->timestamp($name)->nullable();
    }

    /**
     * Colonne classique pour stocker un jeton "remember me" de session longue durée.
     */
    public function rememberToken(): ColumnDefinition
    {
        return $this->string('remember_token', 100)->nullable();
    }

    /**
     * Ajoute une paire de colonnes pour une relation polymorphique (ex : un
     * commentaire, un fichier média ou une notification pouvant appartenir à
     * n'importe quel type d'entité) : `{name}_type` (classe/nom du modèle
     * concerné) et `{name}_id` (identifiant de l'enregistrement visé).
     *
     * $nullable=true quand la relation est optionnelle (ex : une notification
     * ou un log d'activité qui n'est pas toujours rattaché à une entité précise).
     */
    public function morphs(string $name, bool $nullable = false): void
    {
        $type = $this->string($name . '_type');
        $id = $this->foreignId($name . '_id')->index();

        if ($nullable) {
            $type->nullable();
            $id->nullable();
        }
    }

    /**
     * Déclare une contrainte UNIQUE portant sur plusieurs colonnes à la fois
     * (contrairement à ColumnDefinition::unique(), limitée à une seule colonne).
     * Indispensable sur les tables pivot pour empêcher l'insertion en double
     * d'une même association (ex : le même couple user_id/role_id deux fois).
     *
     * @param list<string> $columns
     */
    public function uniqueCombo(array $columns, ?string $name = null, ?string $where = null): void
    {
        $constraint = [
            'columns' => $columns,
            'name' => $name ?? $this->table . '_' . implode('_', $columns) . '_unique',
        ];
        $where = $this->normalizeWhere($where);
        if ($where !== null) {
            $constraint['where'] = $where;
        }
        $this->uniqueConstraints[] = $constraint;
    }

    public function check(string $expression, ?string $name = null): void
    {
        $expression = trim($expression);
        if ($expression === '') {
            throw new \InvalidArgumentException('A CHECK expression cannot be empty.');
        }
        $this->checks[] = [
            'name' => $name ?? $this->table . '_check_' . (count($this->checks) + 1),
            'expression' => $expression,
        ];
    }

    /**
     * Ajoute un index non-unique portant sur plusieurs colonnes.
     *
     * @param list<string> $columns
     */
    public function index(array $columns, ?string $name = null, ?string $where = null): void
    {
        $index = [
            'columns' => $columns,
            'name' => $name ?? $this->table . '_' . implode('_', $columns) . '_index',
        ];
        $where = $this->normalizeWhere($where);
        if ($where !== null) {
            $index['where'] = $where;
        }
        $this->indexes[] = $index;
    }

    /**
     * @return list<array{columns: list<string>, name: string, where?: string}>
     */
    public function getUniqueConstraints(): array
    {
        return $this->uniqueConstraints;
    }

    /** @return list<array{name: string, expression: string}> */
    public function getChecks(): array
    {
        return $this->checks;
    }

    /**
     * @return list<array{columns: list<string>, name: string, where?: string}>
     */
    public function getIndexes(): array
    {
        return $this->indexes;
    }

    private function normalizeWhere(?string $where): ?string
    {
        if ($where === null) {
            return null;
        }
        $where = trim($where);
        if ($where === '') {
            throw new \InvalidArgumentException('A partial-index condition cannot be empty.');
        }
        return $where;
    }

    /**
     * @return list<ColumnDefinition>
     */
    public function getColumns(): array
    {
        return $this->columns;
    }

    /**
     * @return list<ForeignKeyDefinition>
     */
    public function getForeignKeys(): array
    {
        return $this->foreignKeys;
    }

    public function getTable(): string
    {
        return $this->table;
    }

    private function addColumn(string $name, string $type, bool $primary = false, bool $autoIncrement = false): ColumnDefinition
    {
        $definition = new ColumnDefinition($name, $type, $primary, $autoIncrement);
        $this->columns[] = $definition;

        return $definition;
    }
    /** @var list<array{type: string, name: string, to?: string}> */
    private array $commands = [];

    public function dropColumn(string ...$columns): void
    {
        foreach ($columns as $column) {
            $this->commands[] = ['type' => 'dropColumn', 'name' => $column];
        }
    }

    public function renameColumn(string $from, string $to): void
    {
        $this->commands[] = ['type' => 'renameColumn', 'name' => $from, 'to' => $to];
    }

    /** @param string|list<string> $index Nom de l'index, ou liste de colonnes (nom généré). */
    public function dropIndex(string|array $index): void
    {
        $this->commands[] = ['type' => 'dropIndex', 'name' => $this->resolveName($index, 'index')];
    }

    /** @param string|list<string> $unique */
    public function dropUnique(string|array $unique): void
    {
        $this->commands[] = ['type' => 'dropUnique', 'name' => $this->resolveName($unique, 'unique')];
    }

    /**
     * @param string|list<string> $foreign Nom de la contrainte, ou colonnes.
     * Vérifiez que `{table}_{colonnes}_foreign` correspond bien à
     * ForeignKeyDefinition::getConstraintName() ; sinon passez le nom exact.
     */
    public function dropForeign(string|array $foreign): void
    {
        $this->commands[] = ['type' => 'dropForeign', 'name' => $this->resolveName($foreign, 'foreign')];
    }

    public function dropTimestamps(): void
    {
        $this->dropColumn('created_at', 'updated_at');
    }

    public function dropSoftDeletes(string $name = 'deleted_at'): void
    {
        $this->dropColumn($name);
    }

    /** @return list<array{type: string, name: string, to?: string}> */
    public function getCommands(): array
    {
        return $this->commands;
    }
    /** Réservé au diff de schéma : réinjecte une définition déjà construite. */
    public function adopt(ColumnDefinition $column, ?ForeignKeyDefinition $foreignKey = null): void
    {
        $this->columns[] = $column;

        if ($foreignKey !== null) {
            $this->foreignKeys[] = $foreignKey;
        }
    }
    /** @param string|list<string> $nameOrColumns */
    private function resolveName(string|array $nameOrColumns, string $suffix): string
    {
        return is_array($nameOrColumns)
            ? $this->table . '_' . implode('_', $nameOrColumns) . '_' . $suffix
            : $nameOrColumns;
    }
}
