<?php

declare(strict_types=1);

namespace Core\Support\Data;

use ArrayAccess;
use Countable;
use IteratorAggregate;
use JsonSerializable;
use Core\Support\Data\Concerns\{ArrayAccessible, DataAccess, DataCollection, DataEmptiness, DataExport, DataManipulation, DataStatistics, DataTransformation};
use Core\Validation\RuleInterface;
use Core\Validation\Validator;

/**
 * Conteneur de données léger, sans dépendances externes.
 *
 * Le comportement est réparti en traits (voir Core\Support\Concerns\*) pour
 * garder chaque responsabilité isolée et testable :
 *
 *  - DataAccess        : get/set/has/remove/forget/hasOnly/hasAny/hasAll
 *  - DataManipulation   : push/merge/increment/decrement
 *  - DataEmptiness      : removeNulls/removeEmpty/fillEmpty/isCompletelyEmpty...
 *  - DataTransformation : flatten/keysToSnakeCase/keysToCamelCase/sanitize...
 *  - DataCollection     : only/except/map/filter/where/search/groupBy/pluck...
 *  - DataStatistics     : sum/avg/min/max + accès typés (asInt, asBool...)
 *  - DataExport         : load/toArray/toJson/serialize/toObject...
 *  - ArrayAccessible    : ArrayAccess / Countable / IteratorAggregate / JsonSerializable
 *
 * La validation est déléguée à Core\Validation\Validator : chaque règle est une
 * classe (Core\Validation\Rules\*) construite par Core\Validation\RuleFactory à
 * partir de la syntaxe 'required|min:5|max:120|username|no_sql|no_html|default:1'.
 * Pour ajouter une règle métier : RuleFactory::extend('nom', MaRegle::class),
 * sans modifier cette classe.
 */
class Data implements ArrayAccess, JsonSerializable, IteratorAggregate, Countable
{
    use ArrayAccessible;
    use DataAccess;
    use DataManipulation;
    use DataEmptiness;
    use DataTransformation;
    use DataCollection;
    use DataStatistics;
    use DataExport;
    protected array $data = [];
    protected string $delimiter = '.';

    public function __construct(mixed $input = [], string $delimiter = '.')
    {
        $this->delimiter = $delimiter;
        $this->load($input);
    }

    public static function create(mixed $input = [], string $delimiter = '.'): static
    {
        return new static($input, $delimiter);
    }

    // ==================== VALIDATION (délégué) ====================

    /**
     * Valide les données contenues. Seule la première erreur de chaque champ est conservée.
     * La règle terminale « default » remplace la valeur d'un champ invalide et supprime ses erreurs.
     *
     * @param array<string, array<int, RuleInterface|string>|string> $rules
     *
     * @return array<string, array<int, string>> Erreurs par champ (vide si tout est valide).
     */
    public function validate(array $rules): array
    {
        $validator = new Validator($this->data, $rules, stopOnFirstFailure: true);
        $errors = $validator->errors();
        $this->data = $validator->data();

        return $errors;
    }

    /**
     * @param array<int, RuleInterface|string>|string $rules
     *
     * @return array<int, string>
     */
    public function validateValue(mixed $value, array|string $rules, string $key): array
    {
        $data = $this->data;
        \Core\Support\Arr::set($data, $key, $value);
        $validator = new Validator($data, [$key => $rules], stopOnFirstFailure: true);
        $errors = $validator->errors();
        $validatedValue = \Core\Support\Arr::get($validator->data(), $key);

        if ($validatedValue !== $value) {
            $this->set($key, $validatedValue);
        }

        return $errors;
    }

    /**
     * Enregistre des libellés de champs pour des messages d'erreur plus lisibles.
     */
    public static function addLabel(array $labels): void
    {
        Validator::addLabel($labels);
    }
}
