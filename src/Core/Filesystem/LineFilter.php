<?php

namespace Core\Filesystem;

use InvalidArgumentException;
use RuntimeException;

/**
 * LineFilter — Filtre de lignes chaînable et immutable avec compilation optimisée
 *
 * ## Architecture Performance
 * Les règles sont "compilées" une seule fois en regex avant la lecture.
 * Toutes les chaînes d'un même groupe sont fusionnées en un seul pattern alterné :
 *   ['ERROR','WARN','CRIT'] → /ERROR|WARN|CRIT/i
 *
 * Résultat : au lieu de N appels str_contains() par ligne, un seul preg_match()
 * dispatché par le moteur PCRE en C — ~10× plus rapide sur des tableaux de 50+ termes.
 *
 * ## Utilisation
 * ```php
 * $filter = LineFilter::new()
 *     ->contains(['ERROR', 'CRITICAL'])
 *     ->excludes(['staging', 'test'], caseSensitive: false)
 *     ->notMatches('/health.?check/i')
 *     ->compile();
 *
 * foreach (FileReader::readFiltered('log', 'dns.log', $filter) as $line) {
 *     // Traitement des lignes filtrées
 * }
 * ```
 *
 * ## Règles de filtrage
 * - **Inclusives** : La ligne doit satisfaire la condition
 * - **Exclusives** : La ligne ne doit PAS satisfaire la condition
 * - **AND/OR** : Support des conditions multiples
 * - **Compilation** : Optimisation automatique des performances
 */
final class LineFilter
{
    // =========================================================================
    // CONSTANTES
    // =========================================================================

    private const MODE_INCLUDE = 'include';
    private const MODE_EXCLUDE = 'exclude';
    private const MATCH_OR = 'or';
    private const MATCH_AND = 'and';

    private const COMPILABLE_TYPES = ['contains', 'starts_with', 'ends_with'];
    private const SCALAR_TYPES = ['regex_raw', 'callable', 'not_empty', 'min_length', 'max_length'];

    // =========================================================================
    // PROPRIÉTÉS
    // =========================================================================

    /**
     * Règles brutes (avant compilation)
     *
     * @var array<array{
     *     type: string,
     *     value: mixed,
     *     mode: string,
     *     case: bool,
     *     match: string
     * }>
     */
    private array $rules = [];

    /**
     * Patterns PCRE compilés
     *
     * @var array<array{
     *     pattern: string,
     *     mode: string,
     *     type: string,
     *     match: string
     * }>|null
     */
    private ?array $compiledPatterns = null;

    /**
     * Règles non compilables (callables, longueurs, etc.)
     *
     * @var array<array{
     *     type: string,
     *     value: mixed,
     *     mode: string
     * }>
     */
    private array $compiledScalar = [];

    /**
     * Indique si le filtre a été compilé
     */
    private bool $isCompiled = false;

    // =========================================================================
    // CONSTRUCTEUR
    // =========================================================================

    private function __construct(array $rules = [])
    {
        $this->rules = $rules;
    }

    /**
     * Crée une nouvelle instance de LineFilter
     */
    public static function new(): self
    {
        return new self();
    }

    /**
     * Crée une instance à partir d'un tableau de règles
     *
     * @param array $rules Tableau de règles au format :
     *   [
     *       ['type' => 'contains', 'value' => 'ERROR', 'mode' => 'include'],
     *       ['type' => 'regex', 'value' => '/^DEBUG/', 'mode' => 'exclude']
     *   ]
     */
    public static function fromArray(array $rules): self
    {
        $filter = new self();

        foreach ($rules as $rule) {
            $type = $rule['type'] ?? null;
            $value = $rule['value'] ?? null;
            $mode = $rule['mode'] ?? self::MODE_INCLUDE;
            $caseSensitive = $rule['case'] ?? true;
            $match = $rule['match'] ?? self::MATCH_OR;

            if (!$type || $value === null) {
                throw new InvalidArgumentException("Règle invalide : type et value sont requis");
            }

            $filter = match ($type) {
                'contains' => $filter->contains($value, $caseSensitive, $match === self::MATCH_AND),
                'starts_with' => $filter->startsWith($value, $caseSensitive, $match === self::MATCH_AND),
                'ends_with' => $filter->endsWith($value, $caseSensitive, $match === self::MATCH_AND),
                'regex_raw' => $filter->matches($value),
                'callable' => $filter->where($value),
                'not_empty' => $filter->notEmpty(),
                'min_length' => $filter->minLength((int) $value),
                'max_length' => $filter->maxLength((int) $value),
                default => throw new InvalidArgumentException("Type de règle inconnu : {$type}")
            };

            if ($mode === self::MODE_EXCLUDE) {
                $filter = $filter->invert();
            }
        }

        return $filter;
    }

    // =========================================================================
    // RÈGLES INCLUSIVES
    // =========================================================================

    /**
     * La ligne doit contenir la valeur ou satisfaire le tableau selon $and.
     *
     * @param string|string[] $needle
     * @param bool $caseSensitive Sensibilité à la casse
     * @param bool $and Si true, TOUS les éléments doivent être présents (AND)
     */
    public function contains(
        string|array $needle,
        bool $caseSensitive = true,
        bool $and = false
    ): self {
        return $this->add('contains', $needle, self::MODE_INCLUDE, $caseSensitive, $and ? self::MATCH_AND : self::MATCH_OR);
    }

    /**
     * La ligne doit commencer par la valeur ou satisfaire le tableau selon $and.
     *
     * @param string|string[] $prefix
     */
    public function startsWith(
        string|array $prefix,
        bool $caseSensitive = true,
        bool $and = false
    ): self {
        return $this->add('starts_with', $prefix, self::MODE_INCLUDE, $caseSensitive, $and ? self::MATCH_AND : self::MATCH_OR);
    }

    /**
     * La ligne doit se terminer par la valeur ou satisfaire le tableau selon $and.
     *
     * @param string|string[] $suffix
     */
    public function endsWith(
        string|array $suffix,
        bool $caseSensitive = true,
        bool $and = false
    ): self {
        return $this->add('ends_with', $suffix, self::MODE_INCLUDE, $caseSensitive, $and ? self::MATCH_AND : self::MATCH_OR);
    }

    /**
     * La ligne doit correspondre à l'expression régulière.
     * Le pattern doit inclure ses délimiteurs : '/pattern/flags'
     */
    public function matches(string $pattern): self
    {
        self::assertValidRegex($pattern);
        return $this->add('regex_raw', $pattern, self::MODE_INCLUDE, true, self::MATCH_OR);
    }

    /**
     * La ligne doit satisfaire le prédicat callable.
     *
     * @param callable(string): bool $predicate
     */
    public function where(callable $predicate): self
    {
        return $this->add('callable', $predicate, self::MODE_INCLUDE, true, self::MATCH_OR);
    }

    /** La ligne ne doit pas être vide (après trim). */
    public function notEmpty(): self
    {
        return $this->add('not_empty', null, self::MODE_INCLUDE, true, self::MATCH_OR);
    }

    /** La ligne doit avoir au moins $min caractères (mb_strlen). */
    public function minLength(int $min): self
    {
        if ($min < 0) {
            throw new InvalidArgumentException("minLength doit être >= 0");
        }
        return $this->add('min_length', $min, self::MODE_INCLUDE, true, self::MATCH_OR);
    }

    /** La ligne doit avoir au plus $max caractères (mb_strlen). */
    public function maxLength(int $max): self
    {
        if ($max < 0) {
            throw new InvalidArgumentException("maxLength doit être >= 0");
        }
        return $this->add('max_length', $max, self::MODE_INCLUDE, true, self::MATCH_OR);
    }

    // =========================================================================
    // RÈGLES EXCLUSIVES
    // =========================================================================

    /**
     * La ligne ne doit contenir aucune des valeurs ($and=false) ou
     * pas toutes simultanément ($and=true).
     *
     * @param string|string[] $needle
     */
    public function excludes(
        string|array $needle,
        bool $caseSensitive = true,
        bool $and = false
    ): self {
        return $this->add('contains', $needle, self::MODE_EXCLUDE, $caseSensitive, $and ? self::MATCH_AND : self::MATCH_OR);
    }

    /**
     * La ligne ne doit pas commencer par la valeur ou l'une des valeurs.
     *
     * @param string|string[] $prefix
     */
    public function notStartsWith(
        string|array $prefix,
        bool $caseSensitive = true,
        bool $and = false
    ): self {
        return $this->add('starts_with', $prefix, self::MODE_EXCLUDE, $caseSensitive, $and ? self::MATCH_AND : self::MATCH_OR);
    }

    /**
     * La ligne ne doit pas se terminer par la valeur ou l'une des valeurs.
     *
     * @param string|string[] $suffix
     */
    public function notEndsWith(
        string|array $suffix,
        bool $caseSensitive = true,
        bool $and = false
    ): self {
        return $this->add('ends_with', $suffix, self::MODE_EXCLUDE, $caseSensitive, $and ? self::MATCH_AND : self::MATCH_OR);
    }

    /** La ligne ne doit PAS correspondre à l'expression régulière. */
    public function notMatches(string $pattern): self
    {
        self::assertValidRegex($pattern);
        return $this->add('regex_raw', $pattern, self::MODE_EXCLUDE, true, self::MATCH_OR);
    }

    /**
     * La ligne ne doit pas satisfaire le prédicat callable.
     *
     * @param callable(string): bool $predicate
     */
    public function whereNot(callable $predicate): self
    {
        return $this->add('callable', $predicate, self::MODE_EXCLUDE, true, self::MATCH_OR);
    }

    // =========================================================================
    // INVERTION
    // =========================================================================

    /**
     * Inverse toutes les règles (include ↔ exclude).
     * Utile pour créer un filtre négatif.
     */
    public function invert(): self
    {
        $clone = clone $this;
        
        foreach ($clone->rules as &$rule) {
            $rule['mode'] = $rule['mode'] === self::MODE_INCLUDE 
                ? self::MODE_EXCLUDE 
                : self::MODE_INCLUDE;
        }
        
        $clone->compiledPatterns = null;
        $clone->isCompiled = false;
        
        return $clone;
    }

    // =========================================================================
    // COMPILATION
    // =========================================================================

    /**
     * Compile toutes les règles en patterns PCRE fusionnés.
     * Doit être appelé avant de passer le filtre à FileReader::readFiltered().
     *
     * @return $this
     */
    public function compile(): self
    {
        if ($this->isCompiled) {
            return $this;
        }

        $this->compiledPatterns = [];
        $this->compiledScalar = [];

        // Grouper les règles compilables
        $groups = [];
        foreach ($this->rules as $rule) {
            $type = $rule['type'];
            $mode = $rule['mode'];
            $cs = $rule['case'];
            $match = $rule['match'];
            $value = $rule['value'];

            // Règles non compilables
            if (in_array($type, self::SCALAR_TYPES, true)) {
                $this->compiledScalar[] = [
                    'type' => $type,
                    'value' => $value,
                    'mode' => $mode,
                ];
                continue;
            }

            // Normaliser en tableau
            $terms = is_array($value) ? $value : [$value];
            $groupKey = "{$mode}-{$type}-" . ($cs ? '1' : '0') . "-{$match}";
            
            if (!isset($groups[$groupKey])) {
                $groups[$groupKey] = [];
            }
            $groups[$groupKey] = array_merge($groups[$groupKey], $terms);
        }

        // Compiler chaque groupe
        foreach ($groups as $groupKey => $terms) {
            $this->compileGroup($groupKey, $terms);
        }

        $this->isCompiled = true;
        return $this;
    }

    /**
     * Compile un groupe de règles en un pattern PCRE
     */
    private function compileGroup(string $groupKey, array $terms): void
    {
        [$mode, $type, $csStr, $match] = explode('-', $groupKey, 4);
        $cs = $csStr === '1';
        $flags = $cs ? '' : 'i';
        
        // Échapper les termes
        $escaped = array_map('preg_quote', $terms, array_fill(0, count($terms), '/'));

        if ($match === self::MATCH_OR) {
            // Mode OR : alternance simple
            $pattern = $this->buildOrPattern($type, $escaped, $flags);
        } else {
            // Mode AND : lookaheads cumulés
            $pattern = $this->buildAndPattern($type, $escaped, $flags);
        }

        $this->compiledPatterns[] = [
            'pattern' => $pattern,
            'mode' => $mode,
            'type' => $type,
            'match' => $match,
        ];
    }

    /**
     * Construit un pattern OR
     */
    private function buildOrPattern(string $type, array $escaped, string $flags): string
    {
        $alternation = implode('|', $escaped);
        
        return match ($type) {
            'contains' => "/(?:{$alternation})/{$flags}",
            'starts_with' => "/^(?:{$alternation})/{$flags}",
            'ends_with' => "/(?:{$alternation})\$/{$flags}",
            default => throw new RuntimeException("Type de règle inattendu : {$type}")
        };
    }

    /**
     * Construit un pattern AND avec lookaheads
     */
    private function buildAndPattern(string $type, array $escaped, string $flags): string
    {
        return match ($type) {
            'contains' => "/^" . implode('', array_map(fn(string $e) => "(?=.*{$e})", $escaped)) . "/{$flags}s",
            'starts_with' => "/^" . implode('', array_map(fn(string $e) => "(?={$e})", $escaped)) . "/{$flags}",
            'ends_with' => "/" . implode('.*', $escaped) . "\$/{$flags}",
            default => throw new RuntimeException("Type de règle inattendu : {$type}")
        };
    }

    // =========================================================================
    // ÉVALUATION
    // =========================================================================

    /**
     * Évalue toutes les règles sur une ligne.
     * Court-circuite au premier échec (AND global entre règles).
     */
    public function passes(string $line): bool
    {
        // Auto-compilation si oubliée
        if (!$this->isCompiled) {
            $this->compile();
        }

        // Évaluer les patterns compilés
        foreach ($this->compiledPatterns as $compiled) {
            $matched = (bool) preg_match($compiled['pattern'], $line);
            $expected = ($compiled['mode'] === self::MODE_INCLUDE);
            
            if ($matched !== $expected) {
                return false;
            }
        }

        // Évaluer les règles scalaires
        foreach ($this->compiledScalar as $rule) {
            if (!$this->evaluateScalar($rule, $line)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Évalue les règles non compilables
     */
    private function evaluateScalar(array $rule, string $line): bool
    {
        $result = match ($rule['type']) {
            'regex_raw' => (bool) preg_match($rule['value'], $line),
            'callable' => (bool) ($rule['value'])($line),
            'not_empty' => trim($line) !== '',
            'min_length' => mb_strlen($line) >= $rule['value'],
            'max_length' => mb_strlen($line) <= $rule['value'],
            default => throw new RuntimeException("Type de règle inconnu : {$rule['type']}")
        };

        $expected = ($rule['mode'] === self::MODE_INCLUDE);
        return $result === $expected;
    }

    // =========================================================================
    // MÉTHODES UTILITAIRES
    // =========================================================================

    /**
     * Retourne true si le filtre est vide (laisse tout passer)
     */
    public function isEmpty(): bool
    {
        return empty($this->rules);
    }

    /**
     * Nombre de règles déclarées (avant compilation)
     */
    public function count(): int
    {
        return count($this->rules);
    }

    /**
     * Récupère toutes les règles (brutes)
     *
     * @return array<array{type:string, value:mixed, mode:string, case:bool, match:string}>
     */
    public function getRules(): array
    {
        return $this->rules;
    }

    /**
     * Résumé des patterns compilés pour le débogage
     */
    public function describe(): array
    {
        if (!$this->isCompiled) {
            $this->compile();
        }

        $description = [];

        foreach ($this->compiledPatterns as $c) {
            $description[] = [
                'pattern' => $c['pattern'],
                'mode' => $c['mode'],
                'type' => $c['type'],
                'is_regex' => true
            ];
        }

        foreach ($this->compiledScalar as $r) {
            $description[] = [
                'pattern' => is_callable($r['value']) ? '[callable]' : "[{$r['type']}:{$r['value']}]",
                'mode' => $r['mode'],
                'type' => $r['type'],
                'is_regex' => false
            ];
        }

        return $description;
    }

    /**
     * Exporte le filtre en tableau
     */
    public function toArray(): array
    {
        return array_map(function ($rule) {
            return [
                'type' => $rule['type'],
                'value' => $rule['value'],
                'mode' => $rule['mode'],
                'case' => $rule['case'],
                'match' => $rule['match'],
            ];
        }, $this->rules);
    }

    /**
     * Clone l'instance
     */
    public function __clone()
    {
        $this->compiledPatterns = null;
        $this->isCompiled = false;
    }

    // =========================================================================
    // VALIDATION
    // =========================================================================

    /**
     * Valide une expression régulière
     */
    private static function assertValidRegex(string $pattern): void
    {
        // Vérifier que le pattern a des délimiteurs
        if (!preg_match('/^\/.+\/[a-z]*$/', $pattern)) {
            throw new InvalidArgumentException(
                "Pattern invalide : doit inclure des délimiteurs (ex: '/pattern/i')"
            );
        }

        // Vérifier la validité
        if (@preg_match($pattern, '') === false) {
            throw new InvalidArgumentException("Expression régulière invalide : {$pattern}");
        }
    }

    // =========================================================================
    // INTERNE
    // =========================================================================

    /**
     * Ajoute une règle de manière immutable
     */
    private function add(
        string $type,
        mixed $value,
        string $mode,
        bool $caseSensitive,
        string $match
    ): self {
        // Normaliser les valeurs
        if (in_array($type, self::COMPILABLE_TYPES, true)) {
            $value = is_array($value) ? array_values(array_unique($value)) : [$value];
            
            if (empty($value)) {
                return $this;
            }
        }

        $clone = clone $this;
        $clone->rules[] = [
            'type' => $type,
            'value' => $value,
            'mode' => $mode,
            'case' => $caseSensitive,
            'match' => $match,
        ];
        $clone->isCompiled = false;
        $clone->compiledPatterns = null;

        return $clone;
    }

    // =========================================================================
    // MAGIC METHODS
    // =========================================================================

    /**
     * Représentation textuelle du filtre
     */
    public function __toString(): string
    {
        $parts = [];
        foreach ($this->rules as $rule) {
            $mode = $rule['mode'] === self::MODE_INCLUDE ? '+' : '-';
            $value = is_array($rule['value']) 
                ? '[' . implode(',', $rule['value']) . ']' 
                : (string) $rule['value'];
            $parts[] = "{$mode}{$rule['type']}:{$value}";
        }
        
        return implode(' ', $parts);
    }
}