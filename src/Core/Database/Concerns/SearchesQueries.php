<?php

namespace Core\Database\Concerns;

use InvalidArgumentException;
use PDO;

/**
 * SearchesQueries - Recherche texte, filtres et tri "prêts pour un formulaire"
 *
 * Pensé pour être branché directement sur des paramètres de requête HTTP :
 *
 *   User::query()
 *       ->search(['name', 'email'], $_GET['q'] ?? null)
 *       ->filter($_GET, ['status', 'role' => 'users.role'])
 *       ->sortBy($_GET['sort'] ?? null, $_GET['dir'] ?? null, ['name', 'created_at'], 'created_at', 'DESC')
 *       ->paginate((int) ($_GET['page'] ?? 1), 20);
 *
 * Sécurité : les NOMS de colonnes passés à search()/whereLike() sont validés
 * strictement (identifiant simple ou table.colonne) ; filter() et sortBy()
 * n'acceptent que des colonnes d'une liste blanche. Les VALEURS sont toujours
 * liées (bindings), jamais concaténées.
 *
 * Ce trait s'utilise dans QueryBuilder (il s'appuie sur $this->grammar,
 * $this->connection et addRawWhere()).
 */
trait SearchesQueries
{
    /**
     * Recherche multi-colonnes, multi-mots.
     *
     * Chaque mot du terme doit être trouvé dans AU MOINS UNE des colonnes
     * (ET entre les mots, OU entre les colonnes) :
     * search(['name','email'], 'jean dupont') => (name ou email contient "jean")
     *                                            ET (name ou email contient "dupont").
     *
     * Un terme null / vide est ignoré : le formulaire de recherche vide renvoie
     * simplement la liste complète, sans if côté appelant.
     *
     * @param string|list<string> $columns
     * @param string              $mode       'contains' | 'starts' | 'ends'
     * @param bool                $splitWords false => le terme est cherché tel quel (une seule "phrase")
     */
    public function search(string|array $columns, ?string $term, string $mode = 'contains', bool $splitWords = true): self
    {
        $columns = array_values(array_unique((array) $columns));

        if ($columns === []) {
            throw new InvalidArgumentException('search() requires at least one column.');
        }

        // Validation immédiate (même si le terme est vide) : une faute de frappe
        // sur un nom de colonne doit se voir en dev, pas seulement quand l'utilisateur tape.
        foreach ($columns as $column) {
            $this->normalizeSearchColumn($column);
        }

        $term = trim((string) $term);
        if ($term === '') {
            return $this;
        }

        $maxLength = 100; // borne la taille du motif LIKE
        $maxTerms = 5;    // borne le nombre de conditions générées

        $term = mb_substr($term, 0, $maxLength);
        $tokens = $splitWords ? preg_split('/\s+/u', $term, -1, PREG_SPLIT_NO_EMPTY) : [$term];
        $tokens = array_slice($tokens ?: [], 0, $maxTerms);

        foreach ($tokens as $token) {
            $this->where(function (self $group) use ($columns, $token, $mode): void {
                foreach ($columns as $column) {
                    $group->whereLike($column, $token, $mode, 'OR');
                }
            });
        }

        return $this;
    }

    /**
     * Condition LIKE sûre : les jokers (% _) présents dans $value sont échappés,
     * la valeur est liée, et la casse est ignorée sur tous les SGBD
     * (ILIKE sous PostgreSQL ; LIKE est déjà insensible à la casse en MySQL/SQLite
     * avec les collations par défaut).
     *
     * @param string $mode 'contains' | 'starts' | 'ends'
     */
    public function whereLike(
        string $column,
        string $value,
        string $mode = 'contains',
        string $boolean = 'AND',
        bool $not = false,
    ): self {
        $boolean = strtoupper($boolean);
        if (!in_array($boolean, ['AND', 'OR'], true)) {
            throw new InvalidArgumentException("Invalid boolean operator: $boolean");
        }

        // '!' comme caractère d'échappement : identique sur MySQL, PostgreSQL et
        // SQLite (contrairement à '\', dont l'écriture littérale diffère selon le SGBD).
        $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);

        $pattern = match ($mode) {
            'contains' => "%{$escaped}%",
            'starts'   => "{$escaped}%",
            'ends'     => "%{$escaped}",
            default    => throw new InvalidArgumentException("Invalid search mode: $mode"),
        };

        $operator = ($not ? 'NOT ' : '') . ($this->searchDriver() === 'pgsql' ? 'ILIKE' : 'LIKE');
        $sql = $this->normalizeSearchColumn($column) . " {$operator} ? ESCAPE '!'";

        return $this->addRawWhere($sql, [$pattern], $boolean);
    }

    public function orWhereLike(string $column, string $value, string $mode = 'contains'): self
    {
        return $this->whereLike($column, $value, $mode, 'OR');
    }

    /**
     * Applique des filtres issus d'un tableau (ex. $_GET) en ne retenant que
     * les clés autorisées. Valeurs vides ('' / null / []) ignorées ; tableau => IN.
     *
     * $allowed : liste de colonnes ['status', 'role'] ou correspondance
     * clé publique => colonne réelle ['role' => 'users.role'].
     *
     * @param array<string, mixed>           $input
     * @param array<int|string, string>      $allowed
     */
    public function filter(array $input, array $allowed): self
    {
        foreach ($allowed as $key => $column) {
            $key = is_int($key) ? $column : $key;

            if (!array_key_exists($key, $input)) {
                continue;
            }

            $value = $input[$key];

            if ($value === '' || $value === null || $value === []) {
                continue;
            }

            if (is_array($value)) {
                $this->whereIn($column, array_values($value));
            } else {
                $this->where($column, '=', $value);
            }
        }

        return $this;
    }

    /**
     * Tri piloté par l'utilisateur, limité à une liste blanche. Une colonne ou
     * une direction inconnue retombe silencieusement sur les valeurs par défaut
     * (jamais d'exception pour un ?sort=... malformé).
     *
     * @param array<int|string, string> $allowed colonnes autorisées (liste ou clé publique => colonne réelle)
     */
    public function sortBy(
        ?string $column,
        ?string $direction,
        array $allowed,
        ?string $default = null,
        string $defaultDirection = 'ASC',
    ): self {
        $map = [];
        foreach ($allowed as $key => $real) {
            $map[is_int($key) ? $real : $key] = $real;
        }

        $resolved = ($column !== null && isset($map[$column])) ? $map[$column] : ($map[$default ?? ''] ?? $default);

        if ($resolved === null) {
            return $this;
        }

        $direction = strtoupper((string) $direction);
        if (!in_array($direction, ['ASC', 'DESC'], true)) {
            $direction = strtoupper($defaultDirection) === 'DESC' ? 'DESC' : 'ASC';
        }

        return $this->orderBy($resolved, $direction);
    }

    /**
     * Identifiant strict (colonne ou table.colonne), quoté par le Grammar du SGBD.
     * Volontairement plus strict que SqlValidator::isValidColumnIdentifier(), qui
     * accepte des expressions : ici l'identifiant est injecté dans du SQL brut.
     */
    private function normalizeSearchColumn(string $column): string
    {
        $column = trim($column);

        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*(?:\.[A-Za-z_][A-Za-z0-9_]*)?$/', $column)) {
            throw new InvalidArgumentException("Invalid search column: $column");
        }

        return implode('.', array_map(
            fn (string $part): string => $this->grammar->wrapIdentifier($part),
            explode('.', $column)
        ));
    }

    private function searchDriver(): string
    {
        return (string) $this->connection->getPdo()->getAttribute(PDO::ATTR_DRIVER_NAME);
    }
}
