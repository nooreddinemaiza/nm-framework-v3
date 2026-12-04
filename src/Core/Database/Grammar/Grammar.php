<?php

declare(strict_types=1);

namespace Core\Database\Grammar;

use Core\Database\Builders\WhereBuilder;
use InvalidArgumentException;

/**
 * Le SQL de base (SELECT/INSERT/UPDATE/DELETE, opérateurs WHERE, LIMIT/OFFSET) est
 * quasi identique entre MySQL, PostgreSQL et SQLite modernes : seule la syntaxe de
 * quoting des identifiants diffère (backticks vs guillemets doubles). Les dialectes
 * concrets n'ont donc qu'à fournir wrapIdentifier(). Des différences plus fines
 * (RETURNING, UPSERT, fonctions JSON...) sont hors scope pour l'instant.
 */
abstract class Grammar implements GrammarInterface
{
    protected string $identifierQuote = '`';
    public function wrapIdentifier(string $identifier): string
    {
        $identifier = trim($identifier);

        if ($identifier === '*' || $identifier === '') {
            return $identifier;
        }

        $aliasedIdentifier = $this->wrapAliasedIdentifier($identifier);
        if ($aliasedIdentifier !== null) {
            return $aliasedIdentifier;
        }

        // Les expressions déjà validées par SqlValidator restent intactes;
        // les alias simples ont été séparés et échappés plus haut.
        if (preg_match('/[\s()+\-*\/%]/', $identifier)) {
            return $identifier;
        }

        $quote = $this->identifierQuote;

        $segments = array_map(
            fn(string $segment) => $quote . str_replace($quote, $quote . $quote, trim($segment, "`\"")) . $quote,
            explode('.', $identifier)
        );

        return implode('.', $segments);
    }

    protected function wrapAliasedIdentifier(string $identifier): ?string
    {
        if (preg_match(
            '/^([A-Za-z_][A-Za-z0-9_$]*(?:\.[A-Za-z_][A-Za-z0-9_$]*)*)\s+(?:AS\s+)?([A-Za-z_][A-Za-z0-9_$]*)$/i',
            trim($identifier),
            $matches,
        ) !== 1) {
            return null;
        }

        return $this->wrapIdentifier($matches[1]) . ' AS ' . $this->wrapIdentifier($matches[2]);
    }

    private function compileEmptyWhere(array $where): string
    {
        $col = $this->wrapIdentifier($where['column']);

        return $where['not']
            ? "($col IS NOT NULL AND $col <> '')"
            : "($col IS NULL OR $col = '')";
    }
    /**
     * @param array{boolean:string, type:string, column:string, operator:string, value:mixed} $where
     */
    /**
     * Caractère utilisé pour échapper un identifiant. Redéfinir cette
     * constante (ou surcharger wrapIdentifier) suffit dans la plupart des
     * dialectes pour créer une nouvelle Grammar.
     */
    public function compileSelect(
        string $table,
        array $columns,
        array $wheres,
        array $joins,
        array $groupBy,
        ?string $having,
        array $orders,
        ?int $limit,
        ?int $offset,
        bool $distinct = false,
        bool $forUpdate = false,
    ): string {
        $columnList = empty($columns)
            ? '*'
            : implode(', ', array_map(fn(string $c) => $this->wrapIdentifier($c), $columns));

        $sql = 'SELECT ' . ($distinct ? 'DISTINCT ' : '') . $columnList . ' FROM ' . $this->wrapIdentifier($table);

        $sql .= $this->compileJoins($joins);

        $where = $this->compileWheres($wheres);
        if ($where !== '') {
            $sql .= ' WHERE ' . $where;
        }

        if (!empty($groupBy)) {
            $sql .= ' GROUP BY ' . implode(', ', array_map(fn(string $c) => $this->wrapIdentifier($c), $groupBy));
        }

        if ($having !== null && $having !== '') {
            $sql .= ' HAVING ' . $having;
        }

        $sql .= $this->compileOrders($orders);
        $sql .= $this->compileLimitOffset($limit, $offset);
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }

        return $sql;
    }

    public function compileLockClause(string $mode): string
    {
        return match ($mode) {
            'update' => '',
            'skip_locked' => ' SKIP LOCKED',
            'nowait' => ' NOWAIT',
            default => throw new InvalidArgumentException("Unsupported row-lock mode: {$mode}"),
        };
    }

    public function compileInsert(string $table, array $columns): string
    {
        $columnList = implode(', ', array_map(fn(string $c) => $this->wrapIdentifier($c), $columns));
        $placeholders = implode(', ', array_map(fn(string $c) => ':' . $c, $columns));

        return "INSERT INTO {$this->wrapIdentifier($table)} ($columnList) VALUES ($placeholders)";
    }

    public function compileInsertMany(string $table, array $columns, array $placeholders): string
    {
        if ($placeholders === []) {
            throw new InvalidArgumentException('At least one row is required for a multi-row insert.');
        }

        $columnList = implode(', ', array_map(fn(string $c) => $this->wrapIdentifier($c), $columns));
        $rows = array_map(
            static fn(array $row): string => '(' . implode(', ', array_map(
                static fn(string $placeholder): string => ':' . $placeholder,
                $row
            )) . ')',
            $placeholders
        );

        return "INSERT INTO {$this->wrapIdentifier($table)} ($columnList) VALUES " . implode(', ', $rows);
    }

    public function compileUpdate(string $table, array $columns, array $wheres): string
    {
        $sets = implode(', ', array_map(
            fn(string $c) => "{$this->wrapIdentifier($c)} = :$c",
            $columns
        ));

        $sql = "UPDATE {$this->wrapIdentifier($table)} SET $sets";

        $where = $this->compileWheres($wheres);
        if ($where !== '') {
            $sql .= ' WHERE ' . $where;
        }

        return $sql;
    }

    public function compileDelete(string $table, array $wheres): string
    {
        $sql = "DELETE FROM {$this->wrapIdentifier($table)}";

        $where = $this->compileWheres($wheres);
        if ($where !== '') {
            $sql .= ' WHERE ' . $where;
        }

        return $sql;
    }

    public function compileWheres(array $wheres): string
    {
        if (empty($wheres)) {
            return '';
        }

        $sql = [];

        foreach ($wheres as $index => $where) {
            $prefix = $index === 0 ? '' : " {$where['boolean']} ";

            $sql[] = $prefix . match ($where['type']) {
                'basic' => $this->compileBasicWhere($where),
                'in' => $this->compileInWhere($where),
                'between' => $this->compileBetweenWhere($where),
                'null' => "{$this->wrapIdentifier($where['column'])} {$where['operator']}",
                'empty' => $this->compileEmptyWhere($where),
                'nested' => $this->compileNestedWhere($where),
                'exists' => "{$where['operator']} ({$where['query']})",
                'column' => "{$this->wrapIdentifier($where['first'])} {$where['operator']} {$this->wrapIdentifier($where['second'])}",
                'date' => "{$where['function']}({$this->wrapIdentifier($where['column'])}) {$where['operator']} :{$where['placeholder']}",
                'raw' => $where['sql'],
                default => throw new InvalidArgumentException("Unknown where type: {$where['type']}"),
            };
        }

        return implode('', $sql);
    }

    private function compileBasicWhere(array $where): string
    {
        return "{$this->wrapIdentifier($where['column'])} {$where['operator']} :{$where['placeholder']}";
    }

    private function compileInWhere(array $where): string
    {
        $placeholders = implode(', ', array_map(
            static fn(string $p) => ':' . $p,
            $where['placeholders']
        ));

        return "{$this->wrapIdentifier($where['column'])} {$where['operator']} ($placeholders)";
    }

    private function compileBetweenWhere(array $where): string
    {
        return "{$this->wrapIdentifier($where['column'])} {$where['operator']} :{$where['placeholder1']} AND :{$where['placeholder2']}";
    }

    private function compileNestedWhere(array $where): string
    {
        /** @var WhereBuilder $nested */
        $nested = $where['query'];
        $nestedSql = $this->compileWheres($nested->getWheres());

        return $nestedSql === '' ? '' : "($nestedSql)";
    }

    private function compileJoins(array $joins): string
    {
        if (empty($joins)) {
            return '';
        }

        $sql = [];

        foreach ($joins as $join) {
            $sql[] = match ($join['type']) {
                'simple' => "{$join['join_type']} JOIN {$this->wrapIdentifier($join['table'])} ON "
                    . "{$this->wrapIdentifier($join['first'])} {$join['operator']} {$this->wrapIdentifier($join['second'])}",
                'cross' => "CROSS JOIN {$this->wrapIdentifier($join['table'])}",
                'complex' => $this->compileComplexJoin($join),
                'raw' => $join['sql'],
                default => throw new InvalidArgumentException("Unknown join type: {$join['type']}"),
            };
        }

        return ' ' . implode(' ', $sql);
    }

    private function compileComplexJoin(array $join): string
    {
        $clauses = [];

        foreach ($join['clauses'] as $index => $clause) {
            $boolean = $index === 0 ? '' : " {$clause['boolean']} ";

            $clauses[] = match ($clause['type']) {
                'on' => $boolean . "{$this->wrapIdentifier($clause['first'])} {$clause['operator']} {$this->wrapIdentifier($clause['second'])}",
                'where' => $boolean . "{$this->wrapIdentifier($clause['column'])} {$clause['operator']} :{$clause['placeholder']}",
                'raw' => $boolean . $clause['sql'],
                default => throw new InvalidArgumentException("Unknown join clause type: {$clause['type']}"),
            };
        }

        $conditions = implode('', $clauses);

        return "{$join['join_type']} JOIN {$this->wrapIdentifier($join['table'])} ON $conditions";
    }

    private function compileOrders(array $orders): string
    {
        if (empty($orders)) {
            return '';
        }

        $parts = [];

        foreach ($orders as $order) {
            if (isset($order['type'])) {
                $parts[] = $order['type'] === 'raw' ? $order['sql'] : $this->randomOrderExpression();
            } else {
                $parts[] = "{$this->wrapIdentifier($order['column'])} {$order['direction']}";
            }
        }

        return ' ORDER BY ' . implode(', ', $parts);
    }

    protected function randomOrderExpression(): string
    {
        return 'RAND()';
    }

    private function compileLimitOffset(?int $limit, ?int $offset): string
    {
        $sql = '';

        if ($limit !== null) {
            $sql .= ' LIMIT ' . $limit;
        }

        if ($offset !== null) {
            $sql .= ' OFFSET ' . $offset;
        }

        return $sql;
    }
}
