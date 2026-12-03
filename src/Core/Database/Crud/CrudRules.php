<?php

declare(strict_types=1);

namespace Core\Database\Crud;

use Closure;
use DateTimeImmutable;
use Throwable;

/**
 * Moteur de règles de validation déclaratives d'un modèle.
 *
 * Les règles se déclarent dans CrudConfig (ou via CrudService::rules()) :
 *
 *   Crud::for(User::class)->rules([
 *       'name'  => ['required', 'min:2', 'max:120'],
 *       'email' => ['required', 'email', 'unique'],
 *       'role'  => ['in:admin,editor,user'],
 *       'slug'  => ['regex:/^[a-z0-9-]+$/', 'unique'],
 *       'age'   => ['integer', 'min:18', 'max:120'],
 *       'code'  => [fn (mixed $value, array $data): ?string => $value === 'x' ? 'Interdit.' : null],
 *   ]);
 *
 * Règles disponibles :
 *   required            non vide (absent, null ou chaîne vide = erreur)
 *   email | url | integer | numeric | boolean | date | alpha_dash
 *   min:n | max:n       longueur (texte), valeur (nombre : si « integer » / « numeric »
 *                       est aussi déclarée, ou si la valeur est déjà un nombre), taille (tableau)
 *   in:a,b,c | not_in:a,b,c
 *   regex:/motif/       expression PCRE complète (délimiteurs inclus)
 *   unique              valeur unique dans la table du modèle (CORBEILLE COMPRISE : une ligne
 *                       supprimée en douceur occupe toujours l'index unique de la base)
 *   unique:colonne      idem sur une autre colonne
 *   Closure             fn (mixed $value, array $data): ?string → message d'erreur ou null
 *
 * Comportement :
 *  - Une valeur vide (null / « ») n'est contrôlée QUE par « required » : les autres
 *    règles ne s'appliquent qu'aux valeurs renseignées.
 *  - À la création, un champ absent est traité comme vide ; à la mise à jour, seuls
 *    les champs présents dans les données sont validés.
 *  - « unique » ignore la ligne en cours de modification ($ignoreId).
 *  - La première règle en échec fixe le message du champ.
 *
 * Remarque de concurrence : « unique » est un contrôle applicatif ; deux requêtes
 * simultanées peuvent passer ce contrôle. Gardez un index UNIQUE en base comme
 * filet de sécurité (la violation reste convertie en erreur générique).
 */
final class CrudRules
{
    private const NUMERIC_RULES = ['integer', 'numeric'];

    public function __construct(private readonly CrudConfig $config)
    {
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, string> Erreurs par champ (vide = valide).
     */
    public function validate(array $data, bool $creating, int|string|null $ignoreId = null): array
    {
        $errors = [];

        foreach ($this->config->getRules() as $field => $rules) {
            $field = (string) $field;
            $present = array_key_exists($field, $data);

            if (!$present && !$creating) {
                continue;
            }

            $error = $this->checkField($field, $data[$field] ?? null, $rules, $data, $ignoreId);

            if ($error !== null) {
                $errors[$field] = $error;
            }
        }

        return $errors;
    }

    /**
     * Valide UNE valeur pour un champ (utile pour une validation à la volée).
     *
     * @param array<string, mixed> $data Contexte (autres champs), pour les règles Closure.
     */
    public function validateField(string $field, mixed $value, array $data = [], int|string|null $ignoreId = null): ?string
    {
        $rules = $this->config->getRules()[$field] ?? [];

        return $rules === [] ? null : $this->checkField($field, $value, $rules, $data, $ignoreId);
    }

    /**
     * La valeur est-elle déjà utilisée par une autre ligne (corbeille comprise) ?
     */
    public function isTaken(string $field, mixed $value, int|string|null $ignoreId = null, ?string $column = null): bool
    {
        $column ??= $field;

        if ($value === null || $value === '') {
            return false;
        }

        $query = $this->config->newQuery();

        if ($this->config->usesSoftDeletes()) {
            $query->withTrashed();
        }

        $query->where($column, '=', is_bool($value) ? (int) $value : $value);

        if ($ignoreId !== null && $ignoreId !== '') {
            $query->where($this->config->primaryKey(), '<>', $ignoreId);
        }

        return $query->exists();
    }

    // --- Interne ----------------------------------------------------------------------------------

    /**
     * @param list<string|Closure> $rules
     * @param array<string, mixed> $data
     */
    private function checkField(string $field, mixed $value, array $rules, array $data, int|string|null $ignoreId): ?string
    {
        $names = array_map(static fn (string|Closure $r): string => $r instanceof Closure ? '' : explode(':', $r, 2)[0], $rules);
        $numeric = array_intersect($names, self::NUMERIC_RULES) !== [];
        $blank = $this->isBlank($value);

        if ($blank) {
            return in_array('required', $names, true) ? 'Ce champ est obligatoire.' : null;
        }

        foreach ($rules as $rule) {
            if ($rule instanceof Closure) {
                $message = $rule($value, $data);

                if (is_string($message) && $message !== '') {
                    return $message;
                }

                continue;
            }

            $parts = explode(':', $rule, 2);
            $error = $this->apply($parts[0], $parts[1] ?? null, $field, $value, $numeric, $ignoreId);

            if ($error !== null) {
                return $error;
            }
        }

        return null;
    }

    private function apply(string $name, ?string $arg, string $field, mixed $value, bool $numeric, int|string|null $ignoreId): ?string
    {
        switch ($name) {
            case 'required':
                return null; // Déjà traité (valeur non vide à ce stade).
            case 'email':
                return filter_var($value, FILTER_VALIDATE_EMAIL) === false ? 'Adresse e-mail invalide.' : null;
            case 'url':
                return filter_var($value, FILTER_VALIDATE_URL) === false ? 'URL invalide.' : null;
            case 'integer':
                return filter_var($value, FILTER_VALIDATE_INT) === false ? 'Nombre entier attendu.' : null;
            case 'numeric':
                return is_numeric($value) ? null : 'Nombre attendu.';
            case 'boolean':
                return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) === null ? 'Valeur booléenne attendue.' : null;
            case 'date':
                return $this->isDate($value) ? null : 'Date invalide.';
            case 'alpha_dash':
                return is_string($value) && preg_match('/^[A-Za-z0-9_-]+$/', $value) === 1
                    ? null
                    : 'Lettres, chiffres, tirets et underscores uniquement.';
            case 'min':
                return $this->compare($value, (float) $arg, $numeric, true);
            case 'max':
                return $this->compare($value, (float) $arg, $numeric, false);
            case 'in':
                return in_array((string) $value, $this->list($arg), true) ? null : 'Valeur non autorisée.';
            case 'not_in':
                return in_array((string) $value, $this->list($arg), true) ? 'Valeur non autorisée.' : null;
            case 'regex':
                return $this->matches((string) $arg, $value) ? null : 'Format invalide.';
            case 'unique':
                $column = $arg !== null && $arg !== '' ? $arg : null;

                if ($column !== null && preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $column) !== 1) {
                    throw CrudException::notSupported("Règle unique : colonne invalide « {$column} ».");
                }

                return $this->isTaken($field, $value, $ignoreId, $column) ? 'Cette valeur est déjà utilisée.' : null;
            default:
                throw CrudException::notSupported("Règle de validation inconnue : {$name}.");
        }
    }

    private function compare(mixed $value, float $limit, bool $numeric, bool $isMin): ?string
    {
        if (is_array($value)) {
            $size = (float) count($value);
            $unit = ' élément(s)';
        } elseif ($numeric || is_int($value) || is_float($value)) {
            if (!is_numeric($value)) {
                return null; // Le contrôle de type relève d'integer / numeric.
            }

            $size = (float) $value;
            $unit = '';
        } else {
            $size = (float) mb_strlen((string) $value);
            $unit = ' caractère(s)';
        }

        $shown = $limit == (int) $limit ? (string) (int) $limit : (string) $limit;

        if ($isMin && $size < $limit) {
            return "Minimum {$shown}{$unit}.";
        }

        if (!$isMin && $size > $limit) {
            return "Maximum {$shown}{$unit}.";
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function list(?string $arg): array
    {
        return $arg === null || $arg === '' ? [] : array_map('trim', explode(',', $arg));
    }

    private function matches(string $pattern, mixed $value): bool
    {
        if (is_array($value)) {
            return false;
        }

        $result = @preg_match($pattern, (string) $value);

        if ($result === false) {
            throw CrudException::notSupported("Règle regex invalide : {$pattern}.");
        }

        return $result === 1;
    }

    private function isDate(mixed $value): bool
    {
        if (is_array($value)) {
            return false;
        }

        try {
            new DateTimeImmutable((string) $value);

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    private function isBlank(mixed $value): bool
    {
        return $value === null || (is_string($value) && trim($value) === '');
    }
}
