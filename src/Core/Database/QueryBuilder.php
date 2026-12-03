<?php

namespace Core\Database;

use Core\Database\Builders\AggregateBuilder;
use Core\Database\Builders\JoinBuilder;
use Core\Database\Builders\JoinClause;
use Core\Database\Builders\WhereBuilder;
use Core\Database\Concerns\BuildsQueries;
use Core\Database\Concerns\ExecutesQueries;
use Core\Database\Concerns\ManagesTransactions;
use Core\Database\Concerns\SearchesQueries;
use Core\Database\Grammar\GrammarInterface;
use Core\Database\Validators\SqlValidator;
use Core\Logging\LoggerInterface;
use Core\Logging\NullLogger;
use InvalidArgumentException;
use PDO;
use PDOException;
use RuntimeException;

/**
 * QueryBuilder - Constructeur de requêtes SQL fluide, multi-SGBD.
 *
 * Répartition des responsabilités :
 *  - SqlValidator                : valide/nettoie identifiants, opérateurs, fonctions
 *  - WhereBuilder / JoinBuilder   : construisent une représentation STRUCTURÉE
 *                                   (tableaux) des WHERE / JOIN et gèrent les bindings
 *  - AggregateBuilder             : COUNT/SUM/AVG/MIN/MAX
 *  - GrammarInterface (injecté)   : compile cette représentation en SQL propre
 *                                   au dialecte (MySQL, PostgreSQL, SQLite, ...)
 *  - Connection                   : exécute le SQL compilé via PDO, gère les transactions
 *
 * QueryBuilder lui-même ne concatène plus jamais de SQL final : il délègue
 * toujours au Grammar injecté, ce qui permet de changer de SGBD simplement
 * en changeant l'implémentation de GrammarInterface fournie au constructeur.
 */
class QueryBuilder
{
    use BuildsQueries, ExecutesQueries, ManagesTransactions, SearchesQueries;

    private SqlValidator $validator;
    private WhereBuilder $whereBuilder;
    private JoinBuilder $joinBuilder;
    private AggregateBuilder $aggregateBuilder;

    // État de la requête
    private ?string $table = null;
    private array $columns = ['*'];
    private bool $distinct = false;
    private bool $forUpdate = false;
    private string $lockMode = '';
    private ?int $limit = null;
    private ?int $offset = null;
    private array $orderBy = [];
    private array $groupBy = [];
    private ?string $having = null;
    private array $havingBindings = [];
    private bool $flattenSingleColumn = false;
    // Soft deletes
    private ?string $softDeleteColumn = null;
    private bool $withTrashed = false;
    private bool $onlyTrashed = false;

    // Bindings et cache
    private array $bindings = [];
    private ?string $cachedQuery = null;
    private bool $cacheDirty = true;

    // État courant de la requête CRUD (pour toSql())
    private string $queryType = 'SELECT';
    private array $crudData = [];      // données INSERT / UPDATE
    private array $crudBindings = [];  // bindings générés par les méthodes CRUD

    // Configuration
    private bool $debug = false;
    private const MAX_LIMIT = 10000;
    private const MAX_PER_PAGE = 100;
    private LoggerInterface $logger;
    private ?string $modelClass = null;
    /**
     * Compteur de placeholders. Statique pour garantir l'unicité globale sur
     * toute la durée d'une requête HTTP ; peut être remis à zéro dans les tests
     * via resetPlaceholderCounter().
     */
    private static int $placeholderCounter = 0;

    // ============================================
    // CONSTRUCTEUR
    // ============================================

    public function __construct(
        private readonly Connection $connection,
        private readonly GrammarInterface $grammar,
    ) {
        $this->validator = new SqlValidator();
        $this->whereBuilder = new WhereBuilder($this->validator);
        $this->joinBuilder = new JoinBuilder($this->validator);
        $this->aggregateBuilder = new AggregateBuilder($this->validator);
        $this->logger = new NullLogger();
    }
    public function setLogger(LoggerInterface $logger)
    {
        $this->logger = $logger;
    }
    public function setModelClass(string $modelClass)
    {
        $this->modelClass = $modelClass;
    }
    /**
     * Définit la table cible de la requête (validation incluse).
     * Remplace l'ancien 2e argument du constructeur : le constructeur étant
     * désormais figé sur (Connection, GrammarInterface), la table se fixe
     * via cette méthode fluide, ex: (new QueryBuilder($conn, $grammar))->table('users').
     */
    public function table(string $table): self
    {
        $table = $this->validator->cleanInput($table);

        if (!$this->validator->isValidTableIdentifier($table)) {
            throw new InvalidArgumentException("Invalid table name: $table");
        }

        $this->table = $table;
        $this->invalidateCache();

        return $this;
    }

    /**
     * Crée une nouvelle instance liée à la même Connection/Grammar (utilisé
     * pour les sous-requêtes : whereNested, whereExists, ...).
     */
    private function newQuery(): self
    {
        $query = new static($this->connection, $this->grammar);

        if ($this->table !== null) {
            $query->table($this->table);
        }

        return $query;
    }

    private function ensureTableIsSet(): void
    {
        if ($this->table === null) {
            throw new RuntimeException(
                "No table set on QueryBuilder. Call ->table('name') before building/executing a query."
            );
        }
    }

    /**
     * Active le mode debug
     */
    public function debug(bool $debug = true): self
    {
        $this->debug = $debug;
        return $this;
    }

    public function lockForUpdate(): self
    {
        if ($this->grammar instanceof \Core\Database\Grammar\SqliteGrammar) {
            throw new RuntimeException('SQLite does not support row-level FOR UPDATE locks.');
        }

        $this->forUpdate = true;
        $this->lockMode = 'update';
        $this->invalidateCache();

        return $this;
    }

    public function lockForUpdateIfSupported(): self
    {
        return $this->grammar instanceof \Core\Database\Grammar\SqliteGrammar
            ? $this
            : $this->lockForUpdate();
    }

    public function skipLocked(): self
    {
        if ($this->grammar instanceof \Core\Database\Grammar\SqliteGrammar) {
            throw new RuntimeException('SQLite does not support SKIP LOCKED.');
        }

        $this->forUpdate = true;
        $this->lockMode = 'skip_locked';
        $this->invalidateCache();
        return $this;
    }

    public function lockNoWait(): self
    {
        if ($this->grammar instanceof \Core\Database\Grammar\SqliteGrammar) {
            throw new RuntimeException('SQLite does not support NOWAIT row locks.');
        }

        $this->forUpdate = true;
        $this->lockMode = 'nowait';
        $this->invalidateCache();
        return $this;
    }

    /**
     * Marque le cache comme invalide
     */
    private function invalidateCache(): void
    {
        $this->cacheDirty = true;
        $this->cachedQuery = null;
    }

    /**
     * Retourne le WhereBuilder interne (utilisé par whereNested et whereExists).
     */
    public function getWhereBuilder(): WhereBuilder
    {
        return $this->whereBuilder;
    }

    /**
     * Remet à zéro le compteur de placeholders.
     * À appeler dans setUp() des tests unitaires pour des assertions déterministes.
     */
    public static function resetPlaceholderCounter(): void
    {
        self::$placeholderCounter = 0;
    }

    // ============================================
    // SELECT - Sélection de colonnes
    // ============================================

    public function select(...$columns): self
    {
        if (empty($columns)) {
            $this->columns = ['*'];
            return $this;
        }

        $validatedColumns = [];
        foreach ($columns as $column) {
            if (is_array($column)) {
                foreach ($column as $col) {
                    $validatedColumns[] = $this->validateColumn($col);
                }
            } else {
                $validatedColumns[] = $this->validateColumn($column);
            }
        }

        $this->columns = empty($validatedColumns) ? ['*'] : $validatedColumns;
        // Une seule colonne explicite (hors '*') => get() renverra des valeurs directes
        $this->flattenSingleColumn = count($this->columns) === 1 && $this->columns[0] !== '*';

        $this->invalidateCache();
        return $this;
    }

    private function validateColumn(string $column): string
    {
        $cleanColumn = $this->validator->cleanInput($column);

        if (empty($cleanColumn)) {
            throw new InvalidArgumentException("Column name cannot be empty");
        }

        if (!$this->validator->isValidColumnIdentifier($cleanColumn)) {
            throw new InvalidArgumentException("Invalid column name: $column");
        }

        return $cleanColumn;
    }

    public function selectRaw(string $expression, array $bindings = []): self
    {
        $this->logger->warning('Using raw SQL in SELECT', [
            'expression' => $expression,
            'bindings_count' => count($bindings),
        ]);

        $cleanExpression = $this->validator->cleanInput($expression);
        $this->columns[] = $cleanExpression;

        foreach ($bindings as $key => $value) {
            $placeholder = is_numeric($key)
                ? $this->createPlaceholder('raw_select_' . $key)
                : ltrim($key, ':');
            $this->bindings[$placeholder] = $value;
        }
        $this->flattenSingleColumn = false;
        $this->invalidateCache();
        return $this;
    }

    public function selectOnly(string $column): self
    {
        return $this->select($column);
    }
    /**
     * Retourne directement la valeur de la première ligne, ou null.
     * Ex: $db->table('users')->where('id', 5)->selectOne('email');  // "a@b.com" | null
     */
    public function selectOne(string $column): mixed
    {
        return $this->value($column);
    }
    public function distinct(bool $distinct = true): self
    {
        $this->distinct = $distinct;
        $this->invalidateCache();
        return $this;
    }

    // ============================================
    // SOFT DELETES
    // ============================================

    /**
     * Active le soft delete sur cette requête : les SELECT excluent
     * automatiquement les lignes où $column n'est pas NULL, et delete()
     * effectue un UPDATE ($column = maintenant) au lieu d'un DELETE physique.
     */
    public function useSoftDeletes(string $column = 'deleted_at'): static
    {
        $this->softDeleteColumn = $this->validateColumn($column);
        $this->invalidateCache();

        return $this;
    }

    /**
     * Inclut les lignes soft-deleted en plus des lignes actives.
     */
    public function withTrashed(): static
    {
        $this->withTrashed = true;
        $this->onlyTrashed = false;
        $this->invalidateCache();

        return $this;
    }

    /**
     * Ne récupère que les lignes soft-deleted.
     */
    public function onlyTrashed(): static
    {
        $this->onlyTrashed = true;
        $this->withTrashed = false;
        $this->invalidateCache();

        return $this;
    }

    // ============================================
    // WHERE - Conditions
    // ============================================

    public function where($column, $operator = '=', $value = null, string $boolean = 'AND'): self
    {
        // String columns may share names with PHP built-ins such as key().
        if (!is_string($column) && is_callable($column)) {
            return $this->whereNested($column, $boolean);
        }

        if (is_array($column)) {
            return $this->whereArray($column, $boolean);
        }

        if ($value === null && $operator !== '=') {
            $value = $operator;
            $operator = '=';
        }

        $whereData = $this->whereBuilder->buildWhere(
            $column,
            $operator,
            $value,
            $boolean,
            fn($col) => $this->createPlaceholder($col)
        );

        $this->whereBuilder->addWhere($whereData);

        if (isset($whereData['bindings'])) {
            $this->bindings = array_merge($this->bindings, $whereData['bindings']);
        }

        $this->invalidateCache();
        return $this;
    }

    private function whereArray(array $conditions, string $boolean = 'AND'): self
    {
        foreach ($conditions as $key => $value) {
            if (is_numeric($key)) {
                if (is_array($value)) {
                    $this->where(...$value);
                }
            } else {
                $this->where($key, '=', $value, $boolean);
            }
        }

        return $this;
    }

    public function orWhere($column, $operator = null, $value = null): self
    {
        return $this->where($column, $operator, $value, 'OR');
    }

    public function whereIn(string $column, array $values, string $boolean = 'AND', bool $not = false): self
    {
        if (empty($values)) {
            throw new InvalidArgumentException("whereIn requires at least one value");
        }

        $whereData = $this->whereBuilder->buildWhereIn(
            $column,
            $values,
            $boolean,
            $not,
            fn($col, $index) => $this->createPlaceholder($col . '_in_' . $index)
        );

        $this->whereBuilder->addWhere($whereData);
        $this->bindings = array_merge($this->bindings, $whereData['bindings']);
        $this->invalidateCache();

        return $this;
    }

    public function whereNotIn(string $column, array $values, string $boolean = 'AND'): self
    {
        return $this->whereIn($column, $values, $boolean, true);
    }

    public function orWhereIn(string $column, array $values): self
    {
        return $this->whereIn($column, $values, 'OR');
    }

    public function orWhereNotIn(string $column, array $values): self
    {
        return $this->whereIn($column, $values, 'OR', true);
    }

    public function whereBetween(string $column, array $values, string $boolean = 'AND', bool $not = false): self
    {
        if (count($values) !== 2) {
            throw new InvalidArgumentException("whereBetween requires exactly 2 values");
        }

        $whereData = $this->whereBuilder->buildWhereBetween(
            $column,
            $values,
            $boolean,
            $not,
            fn($col, $suffix) => $this->createPlaceholder($col . '_between_' . $suffix)
        );

        $this->whereBuilder->addWhere($whereData);
        $this->bindings = array_merge($this->bindings, $whereData['bindings']);
        $this->invalidateCache();

        return $this;
    }

    public function whereNotBetween(string $column, array $values, string $boolean = 'AND'): self
    {
        return $this->whereBetween($column, $values, $boolean, true);
    }

    public function orWhereBetween(string $column, array $values): self
    {
        return $this->whereBetween($column, $values, 'OR');
    }

    public function orWhereNotBetween(string $column, array $values): self
    {
        return $this->whereBetween($column, $values, 'OR', true);
    }

    public function whereNull(string $column, string $boolean = 'AND'): self
    {
        $whereData = $this->whereBuilder->buildWhereNull($column, $boolean, false);
        $this->whereBuilder->addWhere($whereData);
        $this->invalidateCache();

        return $this;
    }

    public function whereNotNull(string $column, string $boolean = 'AND'): self
    {
        $whereData = $this->whereBuilder->buildWhereNull($column, $boolean, true);
        $this->whereBuilder->addWhere($whereData);
        $this->invalidateCache();

        return $this;
    }

    public function orWhereNull(string $column): self
    {
        return $this->whereNull($column, 'OR');
    }

    public function orWhereNotNull(string $column): self
    {
        return $this->whereNotNull($column, 'OR');
    }

    private function whereNested(callable $callback, string $boolean = 'AND'): self
    {
        $query = $this->newQuery();

        try {
            $callback($query);
        } catch (\Exception $e) {
            $this->logger->error('Error in nested where callback', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            throw new RuntimeException(
                "Error in nested WHERE clause: " . $e->getMessage(),
                0,
                $e
            );
        }

        $nestedWheres = $query->getWhereBuilder()->getWheres();

        if (!empty($nestedWheres)) {
            $this->whereBuilder->addWhere([
                'type' => 'nested',
                'query' => $query->getWhereBuilder(),
                'boolean' => strtoupper($boolean),
            ]);

            $this->bindings = array_merge($this->bindings, $query->bindings);
            $this->invalidateCache();
        }

        return $this;
    }

    /**
     * WHERE EXISTS (sous-requête).
     * On vérifie que le callback produit bien une requête SELECT, pour éviter
     * qu'un EXISTS (INSERT ...) syntaxiquement invalide soit généré.
     */
    public function whereExists(callable $callback, string $boolean = 'AND', bool $not = false): self
    {
        $query = $this->newQuery();
        $callback($query);

        if ($query->queryType !== 'SELECT') {
            throw new InvalidArgumentException(
                "whereExists() requires a SELECT subquery, got: {$query->queryType}"
            );
        }

        $subQuery = $query->toSql();
        $subBindings = $query->getBindings();

        $operator = $not ? 'NOT EXISTS' : 'EXISTS';

        $this->whereBuilder->addWhere([
            'type' => 'exists',
            'operator' => $operator,
            'query' => $subQuery,
            'boolean' => strtoupper($boolean),
        ]);

        $this->bindings = array_merge($this->bindings, $subBindings);
        $this->invalidateCache();

        return $this;
    }

    public function whereNotExists(callable $callback, string $boolean = 'AND'): self
    {
        return $this->whereExists($callback, $boolean, true);
    }

    public function orWhereExists(callable $callback): self
    {
        return $this->whereExists($callback, 'OR');
    }

    public function orWhereNotExists(callable $callback): self
    {
        return $this->whereExists($callback, 'OR', true);
    }

    public function whereColumn(string $first, string $operator, string $second, string $boolean = 'AND'): self
    {
        $first = $this->validateColumn($first);
        $second = $this->validateColumn($second);

        $this->validator->validateOperator($operator);

        $this->whereBuilder->addWhere([
            'type' => 'column',
            'first' => $first,
            'operator' => strtoupper($operator),
            'second' => $second,
            'boolean' => strtoupper($boolean),
        ]);

        $this->invalidateCache();
        return $this;
    }

    public function orWhereColumn(string $first, string $operator, string $second): self
    {
        return $this->whereColumn($first, $operator, $second, 'OR');
    }

    public function whereDate(string $column, string $operator, $value, string $boolean = 'AND'): self
    {
        return $this->whereDateBased('DATE', $column, $operator, $value, $boolean);
    }

    public function whereTime(string $column, string $operator, $value, string $boolean = 'AND'): self
    {
        return $this->whereDateBased('TIME', $column, $operator, $value, $boolean);
    }

    public function whereYear(string $column, string $operator, $value, string $boolean = 'AND'): self
    {
        return $this->whereDateBased('YEAR', $column, $operator, $value, $boolean);
    }

    public function whereMonth(string $column, string $operator, $value, string $boolean = 'AND'): self
    {
        return $this->whereDateBased('MONTH', $column, $operator, $value, $boolean);
    }

    public function whereDay(string $column, string $operator, $value, string $boolean = 'AND'): self
    {
        return $this->whereDateBased('DAY', $column, $operator, $value, $boolean);
    }

    private function whereDateBased(string $function, string $column, string $operator, $value, string $boolean): self
    {
        $column = $this->validateColumn($column);
        $this->validator->validateOperator($operator);

        $placeholder = $this->createPlaceholder($column . '_' . strtolower($function));

        $this->whereBuilder->addWhere([
            'type' => 'date',
            'function' => $function,
            'column' => $column,
            'operator' => strtoupper($operator),
            'placeholder' => $placeholder,
            'boolean' => strtoupper($boolean),
        ]);

        $this->bindings[$placeholder] = $value;
        $this->invalidateCache();

        return $this;
    }

    public function whereRaw(string $sql, array $bindings = [], string $boolean = 'AND'): self
    {
        $this->logger->warning('Using raw SQL in WHERE clause', [
            'sql' => $sql,
            'bindings_count' => count($bindings),
        ]);

        return $this->addRawWhere($sql, $bindings, $boolean);
    }

    /**
     * Ajoute une condition brute sans journaliser d'avertissement. Réservé aux
     * méthodes internes qui construisent elles-mêmes un SQL sûr (ex. whereLike()).
     */
    private function addRawWhere(string $sql, array $bindings, string $boolean): self
    {
        $sql = $this->validator->cleanInput($sql);

        $processedBindings = [];
        foreach ($bindings as $key => $value) {
            if (is_numeric($key)) {
                $placeholder = $this->createPlaceholder('raw_' . $key);
                $sql = preg_replace('/\?/', ':' . $placeholder, $sql, 1);
                $processedBindings[$placeholder] = $value;
            } else {
                $placeholder = ltrim($key, ':');
                $processedBindings[$placeholder] = $value;
            }
        }

        $this->whereBuilder->addWhere([
            'type' => 'raw',
            'sql' => $sql,
            'boolean' => strtoupper($boolean),
        ]);

        $this->bindings = array_merge($this->bindings, $processedBindings);
        $this->invalidateCache();

        return $this;
    }

    public function orWhereRaw(string $sql, array $bindings = []): self
    {
        return $this->whereRaw($sql, $bindings, 'OR');
    }

    // ============================================
    // JOIN - Jointures
    // ============================================

    public function join(string $table, $first, ?string $operator = null, ?string $second = null, string $type = 'INNER'): self
    {
        if (is_callable($first)) {
            return $this->joinWithClosure($table, $first, $type);
        }

        $joinData = $this->joinBuilder->buildJoin($table, $first, $operator, $second, $type);
        $this->joinBuilder->addJoin($joinData);
        $this->invalidateCache();

        return $this;
    }

    private function joinWithClosure(string $table, callable $callback, string $type): self
    {
        $table = $this->validator->cleanInput($table);

        if (!$this->validator->isValidTableIdentifier($table)) {
            throw new InvalidArgumentException("Invalid table name: $table");
        }

        $joinClause = new JoinClause($this->validator, $table, $type);
        $callback($joinClause);

        $this->joinBuilder->addJoin([
            'type' => 'complex',
            'join_type' => strtoupper($type),
            'table' => $table,
            'clauses' => $joinClause->getClauses(),
        ]);

        $this->invalidateCache();
        return $this;
    }

    public function leftJoin(string $table, $first, ?string $operator = null, ?string $second = null): self
    {
        return $this->join($table, $first, $operator, $second, 'LEFT');
    }

    public function rightJoin(string $table, $first, ?string $operator = null, ?string $second = null): self
    {
        return $this->join($table, $first, $operator, $second, 'RIGHT');
    }

    public function fullJoin(string $table, $first, ?string $operator = null, ?string $second = null): self
    {
        return $this->join($table, $first, $operator, $second, 'FULL');
    }

    public function crossJoin(string $table): self
    {
        $joinData = $this->joinBuilder->buildCrossJoin($table);
        $this->joinBuilder->addJoin($joinData);
        $this->invalidateCache();

        return $this;
    }

    public function joinRaw(string $sql, array $bindings = []): self
    {
        $sql = $this->validator->cleanInput($sql);

        $this->joinBuilder->addJoin([
            'type' => 'raw',
            'sql' => $sql,
        ]);

        foreach ($bindings as $key => $value) {
            $placeholder = is_numeric($key)
                ? $this->createPlaceholder('join_raw_' . $key)
                : ltrim($key, ':');
            $this->bindings[$placeholder] = $value;
        }

        $this->invalidateCache();
        return $this;
    }

    // ============================================
    // ORDER BY, GROUP BY, HAVING
    // ============================================

    public function orderBy($column, string $direction = 'ASC'): self
    {
        if (is_array($column)) {
            foreach ($column as $col => $dir) {
                if (is_numeric($col)) {
                    $this->orderBy($dir, $direction);
                } else {
                    $this->orderBy($col, $dir);
                }
            }
            return $this;
        }

        $column = $this->validateColumn($column);

        $direction = strtoupper($direction);
        if (!in_array($direction, ['ASC', 'DESC'], true)) {
            throw new InvalidArgumentException("Invalid order direction: $direction");
        }

        $this->orderBy[] = [
            'column' => $column,
            'direction' => $direction,
        ];

        $this->invalidateCache();
        return $this;
    }

    public function orderByDesc(string $column): self
    {
        return $this->orderBy($column, 'DESC');
    }

    public function orderByRaw(string $sql, array $bindings = []): self
    {
        $this->logger->warning('Using raw SQL in ORDER BY', ['sql' => $sql]);

        $sql = $this->validator->cleanInput($sql);

        $this->orderBy[] = [
            'type' => 'raw',
            'sql' => $sql,
        ];

        foreach ($bindings as $key => $value) {
            $placeholder = is_numeric($key)
                ? $this->createPlaceholder('order_raw_' . $key)
                : ltrim($key, ':');
            $this->bindings[$placeholder] = $value;
        }

        $this->invalidateCache();
        return $this;
    }

    public function latest(string $column = 'created_at'): self
    {
        return $this->orderByDesc($column);
    }

    public function oldest(string $column = 'created_at'): self
    {
        return $this->orderBy($column, 'ASC');
    }

    public function inRandomOrder(): self
    {
        $this->orderBy[] = ['type' => 'random'];
        $this->invalidateCache();
        return $this;
    }

    public function groupBy(...$columns): self
    {
        foreach ($columns as $column) {
            if (is_array($column)) {
                $this->groupBy(...$column);
            } else {
                $validated = $this->validateColumn($column);
                $this->groupBy[] = $validated;
            }
        }

        $this->invalidateCache();
        return $this;
    }

    public function groupByRaw(string $sql, array $bindings = []): self
    {
        $this->logger->warning('Using raw SQL in GROUP BY', ['sql' => $sql]);

        $sql = $this->validator->cleanInput($sql);
        $this->groupBy[] = $sql;

        foreach ($bindings as $key => $value) {
            $placeholder = is_numeric($key)
                ? $this->createPlaceholder('group_raw_' . $key)
                : ltrim($key, ':');
            $this->bindings[$placeholder] = $value;
        }

        $this->invalidateCache();
        return $this;
    }

    public function having(string $column, string $operator, $value = null): self
    {
        if ($value === null) {
            $value = $operator;
            $operator = '=';
        }

        $column = $this->validateColumn($column);
        $this->validator->validateOperator($operator);

        $placeholder = $this->createPlaceholder('having_' . $column);
        $this->having = "$column " . strtoupper($operator) . " :$placeholder";
        $this->havingBindings[$placeholder] = $value;

        $this->invalidateCache();
        return $this;
    }

    public function havingRaw(string $sql, array $bindings = []): self
    {
        $this->logger->warning('Using raw SQL in HAVING', ['sql' => $sql]);

        $this->having = $this->validator->cleanInput($sql);

        foreach ($bindings as $key => $value) {
            $placeholder = is_numeric($key)
                ? $this->createPlaceholder('having_raw_' . $key)
                : ltrim($key, ':');
            $this->havingBindings[$placeholder] = $value;
        }

        $this->invalidateCache();
        return $this;
    }

    // ============================================
    // LIMIT, OFFSET, PAGINATION
    // ============================================

    public function limit(?int $limit): self
    {
        if ($limit !== null) {
            if ($limit < 0) {
                throw new InvalidArgumentException("Limit must be positive or null");
            }

            if ($limit > self::MAX_LIMIT) {
                $this->logger->warning('Limit exceeds maximum allowed', [
                    'requested' => $limit,
                    'max' => self::MAX_LIMIT,
                ]);
                $limit = self::MAX_LIMIT;
            }
        }

        $this->limit = $limit;
        $this->invalidateCache();
        return $this;
    }

    public function offset(?int $offset): self
    {
        if ($offset !== null && $offset < 0) {
            throw new InvalidArgumentException("Offset must be positive or null");
        }

        $this->offset = $offset;
        $this->invalidateCache();
        return $this;
    }

    public function take(int $limit): self
    {
        return $this->limit($limit);
    }

    public function skip(int $offset): self
    {
        return $this->offset($offset);
    }

    /**
     * Pagination avec total. Par rapport à une pagination naïve :
     *  - la page est lue AVANT le COUNT, et le COUNT est évité quand la page
     *    n'est pas pleine (cas le plus fréquent : petite liste, dernière page) ;
     *  - une page hors limites retombe sur la dernière page au lieu de renvoyer du vide ;
     *  - le COUNT ignore ORDER BY/LIMIT et gère GROUP BY / HAVING / DISTINCT ;
     *  - le tri est rendu déterministe (clé primaire en départage) pour éviter
     *    doublons et trous entre deux pages.
     */
    public function paginate(int $page = 1, int $perPage = 15): Paginator
    {
        $perPage = $this->normalizePerPage($perPage);
        $page = max(1, min($page, intdiv(PHP_INT_MAX, $perPage)));

        $items = $this->fetchPage($page, $perPage);
        $total = $this->resolveTotal(count($items), $page, $perPage);

        $lastPage = max(1, (int) ceil($total / $perPage));
        if ($page > $lastPage) {
            $page = $lastPage;
            $items = $total === 0 ? [] : $this->fetchPage($page, $perPage);
        }

        return new Paginator($items, $total, $perPage, $page);
    }

    /**
     * Pagination sans COUNT : une seule requête (LIMIT n+1) pour savoir s'il y a une page suivante.
     */
    public function simplePaginate(int $page = 1, int $perPage = 15): array
    {
        $perPage = $this->normalizePerPage($perPage);
        $page = max(1, min($page, intdiv(PHP_INT_MAX, $perPage)));

        $data = $this->withStableOrder()
            ->limit($perPage + 1)
            ->offset(($page - 1) * $perPage)
            ->get();

        $hasMorePages = count($data) > $perPage;

        if ($hasMorePages) {
            array_pop($data);
        }

        return [
            'data' => $data,
            'per_page' => $perPage,
            'current_page' => $page,
            'has_more_pages' => $hasMorePages,
            'has_previous_pages' => $page > 1,
        ];
    }

    /**
     * Pagination par curseur (keyset) : coût constant quelle que soit la profondeur,
     * contrairement à OFFSET. À privilégier pour défilement infini / API / grosses tables.
     *
     * Le tri est imposé par $column, qui doit être unique (ou quasi) et présente
     * dans les colonnes sélectionnées. Le curseur est opaque : renvoyer tel quel
     * `next_cursor` en paramètre `$cursor` pour obtenir la page suivante.
     *
     * @return array{data: array, per_page: int, has_more_pages: bool, next_cursor: string|null}
     */
    public function cursorPaginate(
        int $perPage = 15,
        ?string $cursor = null,
        string $column = 'id',
        string $direction = 'ASC',
    ): array {
        if ($this->flattenSingleColumn) {
            throw new RuntimeException('cursorPaginate() requires full rows; do not select a single column.');
        }

        $direction = strtoupper($direction);
        if (!in_array($direction, ['ASC', 'DESC'], true)) {
            throw new InvalidArgumentException("Invalid order direction: $direction");
        }

        $perPage = $this->normalizePerPage($perPage);
        $column = $this->validateColumn($column);
        $key = $this->extractColumnName($column);

        $query = clone $this;
        $query->orderBy = [];
        $query->orderBy($column, $direction);

        $value = $this->decodeCursor($cursor);
        if ($value !== null) {
            $query->where($column, $direction === 'ASC' ? '>' : '<', $value);
        }

        $rows = $query->limit($perPage + 1)->get();
        $hasMore = count($rows) > $perPage;

        if ($hasMore) {
            array_pop($rows);
        }

        $next = null;
        if ($hasMore) {
            $last = end($rows);
            $next = $this->encodeCursor($last[$key] ?? null);

            if ($next === null) {
                throw new RuntimeException("cursorPaginate(): column '$key' must be part of the selected columns.");
            }
        }

        return [
            'data' => $rows,
            'per_page' => $perPage,
            'has_more_pages' => $hasMore,
            'next_cursor' => $next,
        ];
    }

    private function normalizePerPage(int $perPage): int
    {
        if ($perPage < 1) {
            return 15;
        }

        if ($perPage > self::MAX_PER_PAGE) {
            $this->logger->warning('High per-page value in pagination', ['per_page' => $perPage]);

            return self::MAX_PER_PAGE;
        }

        return $perPage;
    }

    private function fetchPage(int $page, int $perPage): array
    {
        return $this->withStableOrder()
            ->limit($perPage)
            ->offset(($page - 1) * $perPage)
            ->get();
    }

    /**
     * Total sans requête COUNT quand la page lue suffit à le déduire.
     */
    private function resolveTotal(int $fetched, int $page, int $perPage): int
    {
        if ($fetched > 0 && $fetched < $perPage) {
            return ($page - 1) * $perPage + $fetched;
        }

        if ($fetched === 0 && $page === 1) {
            return 0;
        }

        return $this->countForPagination();
    }

    /**
     * COUNT adapté à la pagination : on retire ORDER BY / LIMIT / OFFSET
     * (inutiles, et invalides en PostgreSQL avec un COUNT), et on compte les
     * groupes / lignes distinctes via une sous-requête quand c'est nécessaire.
     */
    private function countForPagination(): int
    {
        $query = clone $this;
        $query->limit = null;
        $query->offset = null;

        // On ne retire l'ORDER BY que s'il ne porte pas de bindings (orderByRaw).
        $hasRawOrder = array_filter($query->orderBy, static fn(array $o): bool => ($o['type'] ?? null) === 'raw') !== [];
        if (!$hasRawOrder) {
            $query->orderBy = [];
        }

        $query->invalidateCache();

        $grouped = $query->groupBy !== [] || $query->having !== null;

        if (!$grouped && !$query->distinct) {
            return $query->count();
        }

        if ($grouped) {
            $query->columns = ['COUNT(*) as aggregate'];
            $query->flattenSingleColumn = false;
            $query->distinct = false;
            $query->invalidateCache();
        }

        $row = $this->connection->selectOne(
            'SELECT COUNT(*) AS aggregate FROM (' . $query->toSql() . ') AS pagination_count',
            $query->getBindings()
        );

        return (int) ($row['aggregate'] ?? 0);
    }

    /**
     * Clone avec un tri déterministe : sans cela, deux lignes à égalité sur la
     * colonne de tri peuvent apparaître sur deux pages (ou aucune). Quand la
     * requête est hydratée en Model (sans jointure ni agrégat), on départage
     * avec la clé primaire.
     */
    private function withStableOrder(): self
    {
        $query = clone $this;

        if (
            $this->modelClass === null
            || $this->distinct
            || $this->groupBy !== []
            || $this->joinBuilder->getJoins() !== []
        ) {
            return $query;
        }

        $class = $this->modelClass;
        $primaryKey = $class::getPrimaryKey();

        foreach ($query->orderBy as $order) {
            if (($order['column'] ?? null) === $primaryKey) {
                return $query;
            }
        }

        return $query->orderBy($primaryKey);
    }

    private function encodeCursor(mixed $value): ?string
    {
        if (!is_scalar($value)) {
            return null;
        }

        return rtrim(strtr(base64_encode(json_encode(['v' => $value], JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
    }

    /**
     * Un curseur illisible est traité comme "pas de curseur" (première page)
     * plutôt que de faire échouer la requête.
     */
    private function decodeCursor(?string $cursor): string|int|float|bool|null
    {
        if ($cursor === null || $cursor === '') {
            return null;
        }

        $json = base64_decode(strtr($cursor, '-_', '+/'), true);
        $data = $json === false ? null : json_decode($json, true);

        if (!is_array($data) || !array_key_exists('v', $data) || !is_scalar($data['v'])) {
            return null;
        }

        return $data['v'];
    }

    // ============================================
    // AGRÉGATS (délégués à AggregateBuilder)
    // ============================================

    public function count(string $column = '*'): int
    {
        return $this->aggregateBuilder->count($this, $column);
    }

    public function min(string $column)
    {
        return $this->aggregateBuilder->min($this, $column);
    }

    public function max(string $column)
    {
        return $this->aggregateBuilder->max($this, $column);
    }

    public function avg(string $column)
    {
        return $this->aggregateBuilder->avg($this, $column);
    }

    public function sum(string $column)
    {
        return $this->aggregateBuilder->sum($this, $column);
    }

    public function aggregate(string $function, string $column)
    {
        return $this->aggregateBuilder->aggregate($this, $function, $column);
    }

    // ============================================
    // EXÉCUTION DE REQUÊTES SELECT
    // ============================================

    /**
     * Exécute la requête SELECT et retourne les lignes BRUTES (tableaux
     * associatifs), sans hydratation. Utilisé en interne par get(), first(),
     * value(), pluck() — chacune décidant ensuite si elle hydrate ou non.
     */
    private function executeSelect(): array
    {
        try {
            $query = $this->toSql();
            $bindings = $this->getAllBindings();

            if ($this->debug) {
                $this->logQuery($query, $bindings);
            }

            $startTime = microtime(true);

            $stmt = $this->connection->getPdo()->prepare($query);
            $stmt->execute(Connection::normalizeBindings($bindings));
            $result = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $executionTime = microtime(true) - $startTime;

            if ($executionTime > 2.0) {
                $this->logger->warning('Slow query detected', [
                    'query' => substr($query, 0, 200),
                    'execution_time' => $executionTime,
                    'bindings_count' => count($bindings),
                ]);
            }

            return $result ?: [];
        } catch (PDOException $e) {
            $this->logger->error('Database query failed', [
                'query' => isset($query) ? substr($query, 0, 200) : 'N/A',
                'error' => $e->getMessage(),
                'code' => $e->getCode(),
            ]);
            throw new RuntimeException(
                "Database query failed: " . $e->getMessage(),
                (int) $e->getCode(),
                $e
            );
        }
    }

    /**
     * Retourne toutes les lignes du résultat, hydratées via hydrate() —
     * instances de Model si setModelClass() a été appelé, sinon tableaux
     * associatifs bruts.
     */
    public function get(): array
    {
        $rows = $this->executeSelect();

        // ['name' => 'Bob'], ['name' => 'Eve']  =>  ['Bob', 'Eve']
        if ($this->flattenSingleColumn) {
            return array_column($rows, $this->extractColumnName($this->columns[0]));
        }

        return array_map($this->hydrate(...), $rows);
    }

    public function first(): Model|array|null
    {
        $this->limit(1);
        $rows = $this->executeSelect();
        return $rows ? $this->hydrate($rows[0]) : null;
    }

    public function firstOrFail(): Model
    {
        $result = $this->first();

        if ($result === null) {
            throw new RuntimeException("No results found for query");
        }

        return $result;
    }

    public function find($id, string $column = 'id'): ?Model
    {
        return $this->where($column, $id)->first();
    }

    public function findOrFail($id, string $column = 'id'): Model
    {
        $result = $this->find($id, $column);

        if ($result === null) {
            throw new RuntimeException("No record found with $column = $id");
        }

        return $result;
    }

    public function exists(): bool
    {
        return $this->count() > 0;
    }

    public function doesntExist(): bool
    {
        return !$this->exists();
    }

    public function value(string $column)
    {
        $column = $this->validateColumn($column);
        $this->select($column);
        $this->limit(1);

        $rows = $this->executeSelect();

        if (empty($rows)) {
            return null;
        }

        $columnName = $this->extractColumnName($column);

        return $rows[0][$columnName] ?? null;
    }

    public function pluck(string $column, ?string $key = null): array
    {
        $column = $this->validateColumn($column);

        $columns = [$column];
        if ($key !== null) {
            $key = $this->validateColumn($key);
            $columns[] = $key;
        }

        $this->select(...$columns);
        $results = $this->executeSelect();

        $columnName = $this->extractColumnName($column);
        $keyName = $key !== null ? $this->extractColumnName($key) : null;

        if ($keyName !== null) {
            return array_column($results, $columnName, $keyName);
        }

        return array_column($results, $columnName);
    }

    private function extractColumnName(string $column): string
    {
        if (preg_match('/(?:AS\s+)?(\w+)$/i', $column, $matches)) {
            return $matches[1];
        }

        if (preg_match('/\.(\w+)$/', $column, $matches)) {
            return $matches[1];
        }

        return $column;
    }

    public function chunk(int $size, callable $callback): bool
    {
        if ($size < 1) {
            throw new InvalidArgumentException("Chunk size must be at least 1");
        }

        $page = 1;

        do {
            $results = (clone $this)
                ->offset(($page - 1) * $size)
                ->limit($size)
                ->get();

            if (empty($results)) {
                break;
            }

            if ($callback($results, $page) === false) {
                return false;
            }

            $page++;
        } while (count($results) === $size);

        return true;
    }

    public function each(callable $callback, int $chunkSize = 1000): bool
    {
        return $this->chunk($chunkSize, function ($results) use ($callback) {
            foreach ($results as $key => $result) {
                if ($callback($result, $key) === false) {
                    return false;
                }
            }
            return true;
        });
    }

    public function cursor(): \Generator
    {
        $query = $this->toSql();
        $bindings = $this->getAllBindings();

        if ($this->debug) {
            $this->logQuery($query, $bindings);
        }

        try {
            $pdo = $this->connection->getPdo();
            $stmt = $pdo->prepare($query);
            $stmt->execute(Connection::normalizeBindings($bindings));

            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                yield $this->hydrate($row);
            }
        } catch (PDOException $e) {
            $this->logger->error('Cursor query failed', [
                'query' => substr($query, 0, 200),
                'error' => $e->getMessage(),
            ]);
            throw new RuntimeException(
                "Cursor query failed: " . $e->getMessage(),
                (int) $e->getCode(),
                $e
            );
        }
    }

    // ============================================
    // INSERT, UPDATE, DELETE
    // ============================================

    private function prepareInsert(array $data): array
    {
        foreach (array_keys($data) as $column) {
            $this->validateColumn($column);
        }

        $this->ensureTableIsSet();

        $query = $this->grammar->compileInsert($this->table, array_keys($data));

        // compileInsert() nomme chaque placeholder d'après le nom de la
        // colonne (ex: ":email") ; les bindings suivent donc directement $data.
        $bindings = $data;

        $this->queryType = 'INSERT';
        $this->crudData = $data;
        $this->crudBindings = $bindings;
        $this->invalidateCache();

        return [$query, $bindings];
    }

    public function insert(array $data): int
    {
        if (empty($data)) {
            throw new InvalidArgumentException("Insert data cannot be empty");
        }

        try {
            [$query, $bindings] = $this->prepareInsert($data);

            if ($this->debug) {
                $this->logQuery($query, $bindings);
            }

            $stmt = $this->connection->getPdo()->prepare($query);
            $stmt->execute(Connection::normalizeBindings($bindings));

            return $stmt->rowCount();
        } catch (PDOException $e) {
            $this->logger->error('Insert failed', [
                'table' => $this->table,
                'error' => $e->getMessage(),
            ]);
            throw new RuntimeException(
                "Insert failed: " . $e->getMessage(),
                (int) $e->getCode(),
                $e
            );
        }
    }

    public function insertGetId(array $data, ?string $sequence = null): int
    {
        $this->insert($data);
        return (int) $this->connection->getPdo()->lastInsertId($sequence);
    }

    public function insertMany(array $rows): int
    {
        if (empty($rows)) {
            throw new InvalidArgumentException("Insert rows cannot be empty");
        }

        $columns = array_keys($rows[0]);
        if ($columns === []) {
            throw new InvalidArgumentException("Insert rows cannot contain empty records");
        }

        foreach ($columns as $column) {
            $this->validateColumn($column);
        }

        foreach ($rows as $index => $row) {
            if (array_keys($row) !== $columns) {
                throw new InvalidArgumentException(
                    "All insert rows must contain the same columns in the same order (row {$index})."
                );
            }
        }

        $this->ensureTableIsSet();
        $maxParameters = 500;
        $chunkSize = max(1, intdiv($maxParameters, count($columns)));
        return $this->connection->transaction(function () use ($rows, $columns, $chunkSize): int {
            $inserted = 0;
            foreach (array_chunk($rows, $chunkSize) as $chunk) {
                $placeholders = [];
                $bindings = [];

                foreach ($chunk as $rowIndex => $row) {
                    $rowPlaceholders = [];
                    foreach ($columns as $column) {
                        $placeholder = $this->createPlaceholder(
                            'bulk_' . $rowIndex . '_' . $column
                        );
                        $rowPlaceholders[] = $placeholder;
                        $bindings[$placeholder] = $row[$column];
                    }
                    $placeholders[] = $rowPlaceholders;
                }

                $query = $this->grammar->compileInsertMany($this->table, $columns, $placeholders);
                $statement = $this->connection->getPdo()->prepare($query);
                $statement->execute(Connection::normalizeBindings($bindings));
                $inserted += $statement->rowCount();
            }

            return $inserted;
        });
    }

    public function upsert(array $data, array $uniqueKeys, array $updateColumns = []): int
    {
        $this->logger->warning('Upsert called - implementation may vary by database');

        $exists = false;
        foreach ($uniqueKeys as $key) {
            if (isset($data[$key])) {
                $exists = $this->where($key, $data[$key])->exists();
                if ($exists)
                    break;
            }
        }

        if ($exists) {
            $updateData = empty($updateColumns)
                ? $data
                : array_intersect_key($data, array_flip($updateColumns));
            return $this->update($updateData);
        } else {
            return $this->insert($data);
        }
    }

    private function prepareUpdate(array $data): array
    {
        foreach (array_keys($data) as $column) {
            $this->validateColumn($column);
        }

        $this->ensureTableIsSet();

        $wheres = $this->whereBuilder->getWheres();
        $query = $this->grammar->compileUpdate($this->table, array_keys($data), $wheres);

        // Les placeholders SET portent le nom de colonne (voir compileUpdate) ;
        // ceux du WHERE ont été générés via createPlaceholder() (toujours
        // suffixés par un compteur), donc aucune collision possible entre les deux.
        $bindings = array_merge($data, $this->bindings);

        $this->queryType = 'UPDATE';
        $this->crudData = $data;
        $this->crudBindings = $bindings;
        $this->invalidateCache();

        return [$query, $bindings];
    }

    public function update(array $data): int
    {
        if (empty($data)) {
            throw new InvalidArgumentException("Update data cannot be empty");
        }

        if (empty($this->whereBuilder->getWheres())) {
            throw new RuntimeException(
                "UPDATE requires WHERE clause for safety. Use updateAll() to update without conditions."
            );
        }

        try {
            [$query, $bindings] = $this->prepareUpdate($data);

            if ($this->debug) {
                $this->logQuery($query, $bindings);
            }

            $stmt = $this->connection->getPdo()->prepare($query);
            $stmt->execute(Connection::normalizeBindings($bindings));

            return $stmt->rowCount();
        } catch (PDOException $e) {
            $this->logger->error('Update failed', [
                'table' => $this->table,
                'error' => $e->getMessage(),
            ]);
            throw new RuntimeException(
                "Update failed: " . $e->getMessage(),
                (int) $e->getCode(),
                $e
            );
        }
    }

    /**
     * UPDATE sans condition (DANGEREUX).
     * On travaille sur un clone pour ne pas polluer l'état du builder courant
     * avec un faux WHERE, puis on synchronise l'état CRUD résultant.
     */
    public function updateAll(array $data, bool $iAmSure = false): int
    {
        if (!$iAmSure) {
            throw new RuntimeException(
                "updateAll() is dangerous and requires explicit confirmation. Pass true as second parameter."
            );
        }

        $this->logger->warning('UPDATE ALL executed', [
            'table' => $this->table,
            'data' => $data,
        ]);

        $clone = clone $this;
        $clone->whereRaw('1=1');

        [$query, $bindings] = $clone->prepareUpdate($data);

        $this->queryType = $clone->queryType;
        $this->crudData = $clone->crudData;
        $this->crudBindings = $clone->crudBindings;
        $this->invalidateCache();

        if ($this->debug) {
            $this->logQuery($query, $bindings);
        }

        $stmt = $this->connection->getPdo()->prepare($query);
        $stmt->execute(Connection::normalizeBindings($bindings));

        return $stmt->rowCount();
    }

    public function updateOrInsert(array $attributes, array $values = []): bool
    {
        $record = (clone $this)->where($attributes)->first();

        if ($record !== null) {
            (clone $this)->where($attributes)->update($values);
            return false;
        } else {
            $this->insert(array_merge($attributes, $values));
            return true;
        }
    }

    public function delete(): int
    {
        $this->ensureTableIsSet();

        if (empty($this->whereBuilder->getWheres())) {
            throw new RuntimeException(
                "DELETE requires WHERE clause for safety. Use deleteAll() to delete without conditions."
            );
        }

        if ($this->softDeleteColumn !== null) {
            return $this->update([$this->softDeleteColumn => $this->currentTimestamp()]);
        }

        return $this->physicalDelete();
    }

    /**
     * Supprime physiquement les lignes, même si useSoftDeletes() est actif
     * sur cette requête (contourne volontairement le soft delete).
     */
    public function forceDelete(): int
    {
        $this->ensureTableIsSet();

        if (empty($this->whereBuilder->getWheres())) {
            throw new RuntimeException(
                "forceDelete() requires WHERE clause for safety. Use forceDeleteAll() to delete without conditions."
            );
        }

        return $this->physicalDelete();
    }

    private function physicalDelete(): int
    {
        $wheres = $this->whereBuilder->getWheres();

        try {
            $query = $this->grammar->compileDelete($this->table, $wheres);
            $bindings = $this->bindings;

            $this->queryType = 'DELETE';
            $this->crudData = [];
            $this->crudBindings = $bindings;
            $this->invalidateCache();

            if ($this->debug) {
                $this->logQuery($query, $bindings);
            }

            $stmt = $this->connection->getPdo()->prepare($query);
            $stmt->execute(Connection::normalizeBindings($bindings));

            return $stmt->rowCount();
        } catch (PDOException $e) {
            $this->logger->error('Delete failed', [
                'table' => $this->table,
                'error' => $e->getMessage(),
            ]);
            throw new RuntimeException(
                "Delete failed: " . $e->getMessage(),
                (int) $e->getCode(),
                $e
            );
        }
    }

    public function deleteAll(bool $iAmSure = false): int
    {
        if (!$iAmSure) {
            throw new RuntimeException(
                "deleteAll() is dangerous and requires explicit confirmation. Pass true as parameter."
            );
        }

        $this->ensureTableIsSet();

        if ($this->softDeleteColumn !== null) {
            return $this->updateAll([$this->softDeleteColumn => $this->currentTimestamp()], true);
        }

        return $this->physicalDeleteAll();
    }

    /**
     * Supprime physiquement toutes les lignes de la table, même si
     * useSoftDeletes() est actif sur cette requête.
     */
    public function forceDeleteAll(bool $iAmSure = false): int
    {
        if (!$iAmSure) {
            throw new RuntimeException(
                "forceDeleteAll() is dangerous and requires explicit confirmation. Pass true as parameter."
            );
        }

        $this->ensureTableIsSet();

        return $this->physicalDeleteAll();
    }

    private function physicalDeleteAll(): int
    {
        $this->logger->warning('DELETE ALL executed', ['table' => $this->table]);

        $clone = clone $this;
        $clone->whereRaw('1=1');

        $query = $this->grammar->compileDelete($this->table, $clone->whereBuilder->getWheres());
        $bindings = $clone->bindings;

        $this->queryType = 'DELETE';
        $this->crudData = [];
        $this->crudBindings = $bindings;
        $this->invalidateCache();

        if ($this->debug) {
            $this->logQuery($query, $bindings);
        }

        $stmt = $this->connection->getPdo()->prepare($query);
        $stmt->execute(Connection::normalizeBindings($bindings));

        return $stmt->rowCount();
    }

    /**
     * Annule un soft delete : remet $softDeleteColumn à NULL pour les lignes
     * correspondant aux conditions WHERE de cette requête.
     */
    public function restore(): int
    {
        if ($this->softDeleteColumn === null) {
            throw new RuntimeException(
                "restore() requires useSoftDeletes() to be configured on this query."
            );
        }

        return $this->update([$this->softDeleteColumn => null]);
    }

    private function currentTimestamp(): string
    {
        return date('Y-m-d H:i:s');
    }

    public function truncate(bool $iAmSure = false): bool
    {
        if (!$iAmSure) {
            throw new RuntimeException(
                "truncate() is dangerous and requires explicit confirmation. Pass true as parameter."
            );
        }

        $this->ensureTableIsSet();

        $this->logger->warning('TRUNCATE executed', ['table' => $this->table]);

        try {
            // TRUNCATE n'apparaît pas dans GrammarInterface (SQLite ne le
            // supporte pas nativement) ; on se contente d'échapper le nom
            // de table via le Grammar courant.
            $query = 'TRUNCATE TABLE ' . $this->grammar->wrapIdentifier($this->table);

            $this->queryType = 'TRUNCATE';
            $this->crudData = [];
            $this->crudBindings = [];
            $this->invalidateCache();

            if ($this->debug) {
                $this->logQuery($query, []);
            }

            $this->connection->getPdo()->exec($query);
            return true;
        } catch (PDOException $e) {
            $this->logger->error('Truncate failed', [
                'table' => $this->table,
                'error' => $e->getMessage(),
            ]);
            throw new RuntimeException(
                "Truncate failed: " . $e->getMessage(),
                (int) $e->getCode(),
                $e
            );
        }
    }

    // ============================================
    // INCREMENT / DECREMENT
    // ============================================

    public function increment(string $column, int $amount = 1, array $extra = []): int
    {
        return $this->incrementOrDecrement($column, $amount, $extra, '+', 'INCREMENT');
    }

    public function decrement(string $column, int $amount = 1, array $extra = []): int
    {
        return $this->incrementOrDecrement($column, $amount, $extra, '-', 'DECREMENT');
    }

    private function incrementOrDecrement(string $column, int $amount, array $extra, string $sign, string $queryType): int
    {
        $column = $this->validateColumn($column);

        if ($amount <= 0) {
            throw new InvalidArgumentException(ucfirst(strtolower($queryType)) . " amount must be positive");
        }

        $this->ensureTableIsSet();

        $wheres = $this->whereBuilder->getWheres();
        if (empty($wheres)) {
            throw new RuntimeException("$queryType requires WHERE clause for safety");
        }

        try {
            $wrappedColumn = $this->grammar->wrapIdentifier($column);
            $amountPlaceholder = strtolower($queryType) . '_amount';

            $extraColumns = array_keys($extra);
            $extraQuery = empty($extraColumns)
                ? ''
                : ', ' . implode(', ', array_map(
                    fn(string $c) => "{$this->grammar->wrapIdentifier($c)} = :$c",
                    $extraColumns
                ));

            // On compile un UPDATE "normal" via le Grammar pour la partie
            // SET.../WHERE..., puis on substitue le SET pour y injecter
            // l'expression column = column ± amount.
            $skeleton = $this->grammar->compileUpdate($this->table, [$column], $wheres);
            $query = preg_replace(
                '/SET\s+.*?(?=\sWHERE|$)/is',
                "SET $wrappedColumn = $wrappedColumn $sign :$amountPlaceholder$extraQuery",
                $skeleton,
                1
            );

            $bindings = array_merge([$amountPlaceholder => $amount], $extra, $this->bindings);

            $this->queryType = $queryType;
            $this->crudData = array_merge([$column => "$column $sign $amount"], $extra);
            $this->crudBindings = $bindings;
            $this->invalidateCache();

            if ($this->debug) {
                $this->logQuery($query, $bindings);
            }

            $stmt = $this->connection->getPdo()->prepare($query);
            $stmt->execute(Connection::normalizeBindings($bindings));

            return $stmt->rowCount();
        } catch (PDOException $e) {
            $this->logger->error("$queryType failed", [
                'column' => $column,
                'amount' => $amount,
                'error' => $e->getMessage(),
            ]);
            throw new RuntimeException(
                "$queryType failed: " . $e->getMessage(),
                (int) $e->getCode(),
                $e
            );
        }
    }

    // ============================================
    // CONSTRUCTION DE REQUÊTES (déléguée au Grammar)
    // ============================================

    private function buildSelectQuery(): string
    {
        if (!$this->cacheDirty && $this->cachedQuery !== null) {
            return $this->cachedQuery;
        }

        $this->ensureTableIsSet();

        $wheres = $this->applySoftDeleteFilter($this->whereBuilder->getWheres());

        $query = $this->grammar->compileSelect(
            $this->table,
            $this->columns === ['*'] ? [] : $this->columns,
            $wheres,
            $this->joinBuilder->getJoins(),
            $this->groupBy,
            $this->having,
            $this->orderBy,
            $this->limit,
            $this->offset,
            $this->distinct,
            $this->forUpdate,
        );

        if ($this->lockMode !== '') {
            if (!is_callable([$this->grammar, 'compileLockClause'])) {
                throw new RuntimeException('The configured SQL grammar does not support this row-lock mode.');
            }
            $query .= $this->grammar->compileLockClause($this->lockMode);
        }

        $this->cachedQuery = $query;
        $this->cacheDirty = false;

        return $query;
    }

    /**
     * Ajoute le filtre soft-delete (deleted_at IS NULL, ou IS NOT NULL avec
     * onlyTrashed()) aux wheres compilés pour un SELECT. On travaille sur une
     * copie plutôt que d'appeler addWhere() sur le WhereBuilder interne, pour
     * ne pas polluer les INSERT/UPDATE/DELETE ni dupliquer la condition si la
     * requête est recompilée (clone, pagination, chunk, ...).
     */
    private function applySoftDeleteFilter(array $wheres): array
    {
        if ($this->softDeleteColumn === null || $this->withTrashed) {
            return $wheres;
        }

        $wheres[] = $this->whereBuilder->buildWhereNull(
            $this->softDeleteColumn,
            'AND',
            $this->onlyTrashed
        );

        return $wheres;
    }

    private function getAllBindings(): array
    {
        return array_merge(
            $this->joinBuilder->getBindings(),
            $this->bindings,
            $this->havingBindings
        );
    }

    // ============================================
    // UTILITAIRES
    // ============================================

    private function createPlaceholder(string $column): string
    {
        self::$placeholderCounter++;
        $cleaned = preg_replace('/[^a-zA-Z0-9_]/', '_', $column);
        $cleaned = substr($cleaned, 0, 30);
        return $cleaned . '_' . self::$placeholderCounter;
    }

    private function logQuery(string $query, array $params = []): void
    {
        $this->logger->debug('SQL Query', [
            'query' => $query,
            'bindings' => $params,
            'bindings_count' => count($params),
        ]);

        if ($this->debug) {
            echo "\n=== DEBUG QUERY ===\n";
            echo "SQL: $query\n";
            echo "Bindings: " . json_encode($params, JSON_PRETTY_PRINT) . "\n";
            echo "===================\n\n";
        }
    }

    // ============================================
    // toSql / getBindings — API publique unifiée
    // ============================================

    public function toSql(): string
    {
        return match ($this->queryType) {
            'INSERT' => $this->prepareInsertSql(),
            'UPDATE', 'INCREMENT', 'DECREMENT' => $this->crudSqlOrFail(),
            'DELETE' => $this->crudSqlOrFail(),
            'TRUNCATE' => $this->crudSqlOrFail(),
            default => $this->buildSelectQuery(),
        };
    }

    /**
     * Pour INSERT/UPDATE/DELETE/INCREMENT/DECREMENT/TRUNCATE, le SQL a déjà
     * été calculé et mis en cache par la méthode CRUD correspondante
     * (prepareInsert/prepareUpdate/delete/increment/decrement/truncate) au
     * moment de son appel, via $this->grammar. On se contente ici de le
     * recompiler à l'identique si toSql() est appelé indépendamment (ex:
     * debug, tests) — utile car ces méthodes n'ont pas toutes mis en cache
     * la chaîne SQL elle-même, seulement les bindings.
     */
    private function crudSqlOrFail(): string
    {
        $this->ensureTableIsSet();

        return match ($this->queryType) {
            'UPDATE', 'INCREMENT', 'DECREMENT' => $this->grammar->compileUpdate(
                $this->table,
                array_keys($this->crudData),
                $this->whereBuilder->getWheres()
            ),
            'DELETE' => $this->grammar->compileDelete($this->table, $this->whereBuilder->getWheres()),
            'TRUNCATE' => 'TRUNCATE TABLE ' . $this->grammar->wrapIdentifier($this->table),
            default => throw new RuntimeException("Cannot rebuild SQL for query type: {$this->queryType}"),
        };
    }

    private function prepareInsertSql(): string
    {
        if (empty($this->crudData)) {
            throw new RuntimeException("No INSERT data available. Call insert() first.");
        }

        $this->ensureTableIsSet();

        return $this->grammar->compileInsert($this->table, array_keys($this->crudData));
    }

    public function getBindings(): array
    {
        return match ($this->queryType) {
            'INSERT', 'UPDATE', 'INCREMENT',
            'DECREMENT', 'DELETE' => $this->crudBindings,
            'TRUNCATE' => [],
            default => $this->getAllBindings(),
        };
    }

    public function toArray(): array
    {
        return [
            'type' => $this->queryType,
            'sql' => $this->toSql(),
            'bindings' => $this->getBindings(),
            'table' => $this->table,
            'wheres' => $this->whereBuilder->getWheres(),
            'joins' => $this->joinBuilder->getJoins(),
            'orders' => $this->orderBy,
            'groups' => $this->groupBy,
            'having' => $this->having,
            'limit' => $this->limit,
            'offset' => $this->offset,
            'distinct' => $this->distinct,
            'for_update' => $this->forUpdate,
            'lock_mode' => $this->lockMode,
        ];
    }

    public function dd(): void
    {
        var_dump($this->toArray());
        die();
    }

    public function dump(): self
    {
        var_dump($this->toArray());
        return $this;
    }

    public function reset(): self
    {
        $this->whereBuilder = new WhereBuilder($this->validator);
        $this->joinBuilder = new JoinBuilder($this->validator);
        $this->bindings = [];
        $this->orderBy = [];
        $this->groupBy = [];
        $this->having = null;
        $this->havingBindings = [];
        $this->limit = null;
        $this->offset = null;
        $this->columns = ['*'];
        $this->distinct = false;
        $this->forUpdate = false;
        $this->lockMode = '';
        $this->queryType = 'SELECT';
        $this->crudData = [];
        $this->crudBindings = [];
        $this->flattenSingleColumn = false;
        $this->invalidateCache();

        return $this;
    }

    public function clone(): self
    {
        return clone $this;
    }

    public function __clone()
    {
        $this->whereBuilder = clone $this->whereBuilder;
        $this->joinBuilder = clone $this->joinBuilder;
        $this->aggregateBuilder = clone $this->aggregateBuilder;
        $this->invalidateCache();
    }

    public function __toString(): string
    {
        return $this->toSql();
    }

    // ============================================
    // Getters/Setters pour AggregateBuilder
    // ============================================

    public function getColumns(): array
    {
        return $this->columns;
    }

    public function getLimit(): ?int
    {
        return $this->limit;
    }

    public function getOffset(): ?int
    {
        return $this->offset;
    }

    public function setColumns(array $columns): void
    {
        $this->columns = $columns;
        $this->flattenSingleColumn = false;
        $this->invalidateCache();
    }

    public function setLimit(?int $limit): void
    {
        $this->limit = $limit;
        $this->invalidateCache();
    }

    public function setOffset(?int $offset): void
    {
        $this->offset = $offset;
        $this->invalidateCache();
    }

    public function getValidator(): SqlValidator
    {
        return $this->validator;
    }

    /**
     * Accès à la connexion sous-jacente.
     */
    public function getConnection(): Connection
    {
        return $this->connection;
    }

    /**
     * Accès au Grammar courant (utile pour compiler manuellement du SQL,
     * ex: dans des scopes ou des macros personnalisées).
     */
    public function getGrammar(): GrammarInterface
    {
        return $this->grammar;
    }
    /**
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): Model|array
    {
        $class = $this->modelClass;

        return $this->modelClass ? $class::newFromRow($row) : $row;
    }
}
