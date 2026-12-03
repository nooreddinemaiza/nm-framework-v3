<?php

declare(strict_types=1);

namespace Core\Validation;

use Core\Exceptions\Http\UnprocessableEntityException;
use Core\Support\Arr;

final class Validator
{
    /** @var array<string, string> Libellés lisibles : champ => nom affiché dans les messages. */
    private static array $labels = [];

    private bool $validated = false;

    /** @var array<string, list<string>> */
    private array $errors = [];

    /** @var array<string, mixed> */
    private array $data;

    /**
     * @param array<string, mixed> $data
     * @param array<string, array<int, RuleInterface|string>|string> $rules Champ => règles :
     *        chaîne « pipe » ('required|min:5'), ou liste de noms de règles / objets RuleInterface.
     * @param bool $stopOnFirstFailure Si true, ne garde que la première erreur de chaque champ.
     */
    public function __construct(
        array $data,
        private readonly array $rules,
        private readonly bool $stopOnFirstFailure = false,
    ) {
        $this->data = $data;
    }

    /**
     * Enregistre des libellés de champs pour des messages plus lisibles :
     * addLabel(['username' => "nom d'utilisateur"]) donne
     * « Le champ nom d'utilisateur doit être … ».
     *
     * @param array<string, string> $labels
     */
    public static function addLabel(array $labels): void
    {
        self::$labels = array_merge(self::$labels, $labels);
    }

    public static function label(string $field): string
    {
        return self::$labels[$field] ?? $field;
    }

    /**
     * Valide une seule valeur pour un champ donné.
     *
     * @param array<int, RuleInterface|string>|string $rules
     * @param array<string, mixed> $data Données complètes, pour les règles comparatives (confirm, same, different…)
     *
     * @return list<string> Messages d'erreur (vide si la valeur est valide).
     */
    public static function validateField(
        mixed $value,
        array|string $rules,
        string $field,
        array $data = [],
        bool $stopOnFirstFailure = false,
    ): array {
        $errors = [];
        $label = self::label($field);
        $parsedRules = RuleFactory::parse($rules);
        $defaultRule = null;

        foreach ($parsedRules as $index => $rule) {
            if ($rule instanceof DefaultValueRuleInterface) {
                if ($index !== array_key_last($parsedRules)) {
                    throw new \InvalidArgumentException('La règle « default » doit être la dernière règle du champ.');
                }

                $defaultRule = $rule;
            }
        }

        foreach ($parsedRules as $rule) {
            if ($rule instanceof DefaultValueRuleInterface) {
                continue;
            }

            if ($rule->passes($field, $value, $data)) {
                continue;
            }

            $errors[] = $rule->message($label);

            if ($stopOnFirstFailure) {
                break;
            }
        }

        if ($defaultRule !== null && $errors !== []) {
            return [];
        }

        return $errors;
    }

    public function passes(): bool
    {
        $this->ensureValidated();

        return $this->errors === [];
    }

    public function fails(): bool
    {
        return !$this->passes();
    }

    /**
     * @return array<string, list<string>>
     */
    public function errors(): array
    {
        $this->ensureValidated();

        return $this->errors;
    }

    /**
     * @return array<string, mixed>
     */
    public function data(): array
    {
        $this->ensureValidated();

        return $this->data;
    }

    /**
     * Retourne les données correspondant aux champs qui ont des règles définies.
     *
     * @return array<string, mixed>
     * @throws UnprocessableEntityException Si la validation échoue (422, transporte les erreurs).
     */
    public function validated(): array
    {
        if ($this->fails()) {
            throw new UnprocessableEntityException($this->errors());
        }

        $result = [];

        foreach (array_keys($this->rules) as $field) {
            if (array_key_exists($field, $this->data)) {
                $result[$field] = $this->data[$field];
            }
        }

        return $result;
    }

    private function ensureValidated(): void
    {
        if ($this->validated) {
            return;
        }

        $this->validated = true;

        foreach ($this->rules as $field => $fieldRules) {
            $field = (string) $field;
            $value = Arr::get($this->data, $field);
            $parsedRules = RuleFactory::parse($fieldRules);
            $defaultRule = null;
            $fieldErrors = [];

            foreach ($parsedRules as $index => $rule) {
                if ($rule instanceof DefaultValueRuleInterface) {
                    if ($index !== array_key_last($parsedRules)) {
                        throw new \InvalidArgumentException('La règle « default » doit être la dernière règle du champ.');
                    }

                    $defaultRule = $rule;
                }
            }

            foreach ($parsedRules as $rule) {
                if ($rule instanceof DefaultValueRuleInterface) {
                    continue;
                }

                if ($rule->passes($field, $value, $this->data)) {
                    continue;
                }

                $fieldErrors[] = $rule->message(self::label($field));

                if ($this->stopOnFirstFailure) {
                    break;
                }
            }

            if ($defaultRule !== null && $fieldErrors !== []) {
                $value = $defaultRule->defaultValue();
                Arr::set($this->data, $field, $value);
                $fieldErrors = [];
            }

            if ($fieldErrors !== []) {
                $this->errors[$field] = $fieldErrors;
            }
        }
    }
}
