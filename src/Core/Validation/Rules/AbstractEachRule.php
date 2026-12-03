<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

use Core\Validation\RuleInterface;

/**
 * Base des règles « scalaires » : appliquées telles quelles à une valeur simple,
 * ou élément par élément quand la valeur est un tableau.
 *
 * Exemple : 'ids' => 'array|uuid|no_sql|no_html' valide CHAQUE élément et
 * indique dans le message les index fautifs.
 *
 * Conventions :
 *  - une valeur vide (null ou '') est ignorée : c'est à 'required' d'imposer la présence ;
 *  - un sous-tableau imbriqué n'est jamais valide pour une règle scalaire.
 *
 * L'instance mémorise les index fautifs du dernier appel à passes() afin de les
 * afficher dans message() : le Validator appelle toujours les deux à la suite.
 */
abstract class AbstractEachRule implements RuleInterface
{
    /** @var list<int|string> */
    private array $invalidKeys = [];

    final public function passes(string $field, mixed $value, array $data): bool
    {
        $this->invalidKeys = [];

        if ($value === null || $value === '') {
            return true;
        }

        if (!is_array($value)) {
            return $this->check($value, $data);
        }

        foreach ($value as $key => $item) {
            if (is_array($item) || !$this->check($item, $data)) {
                $this->invalidKeys[] = $key;
            }
        }

        return $this->invalidKeys === [];
    }

    final public function message(string $field): string
    {
        $text = $this->text($field);

        if ($this->invalidKeys !== []) {
            $text .= ' (élément(s) invalide(s) : ' . implode(', ', $this->invalidKeys) . ')';
        }

        return $text . '.';
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return bool true si l'élément (jamais un tableau) est VALIDE.
     */
    abstract protected function check(mixed $value, array $data): bool;

    /**
     * Phrase d'erreur, sans point final.
     */
    abstract protected function text(string $field): string;

    protected static function str(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
