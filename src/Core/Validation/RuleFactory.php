<?php

declare(strict_types=1);

namespace Core\Validation;

use Core\Validation\Rules\AlphaDashRule;
use Core\Validation\Rules\AlphaNumRule;
use Core\Validation\Rules\AlphaRule;
use Core\Validation\Rules\ArrayRule;
use Core\Validation\Rules\BetweenRule;
use Core\Validation\Rules\BooleanRule;
use Core\Validation\Rules\ConfirmRule;
use Core\Validation\Rules\ContainsRule;
use Core\Validation\Rules\DateComparisonRule;
use Core\Validation\Rules\DateRule;
use Core\Validation\Rules\DateTimeRule;
use Core\Validation\Rules\DefaultRule;
use Core\Validation\Rules\DecimalRule;
use Core\Validation\Rules\DifferentRule;
use Core\Validation\Rules\DistinctRule;
use Core\Validation\Rules\EmailRule;
use Core\Validation\Rules\EndsWithRule;
use Core\Validation\Rules\FileRule;
use Core\Validation\Rules\ImageRule;
use Core\Validation\Rules\InRule;
use Core\Validation\Rules\IntegerRule;
use Core\Validation\Rules\IpRule;
use Core\Validation\Rules\JsonRule;
use Core\Validation\Rules\LowercaseRule;
use Core\Validation\Rules\MacRule;
use Core\Validation\Rules\MaxRule;
use Core\Validation\Rules\MaxSizeRule;
use Core\Validation\Rules\MimesRule;
use Core\Validation\Rules\MinRule;
use Core\Validation\Rules\MultipleOfRule;
use Core\Validation\Rules\NegativeRule;
use Core\Validation\Rules\NoHtmlRule;
use Core\Validation\Rules\NoSpacesRule;
use Core\Validation\Rules\NoSqlRule;
use Core\Validation\Rules\NotInRule;
use Core\Validation\Rules\NumberComparisonRule;
use Core\Validation\Rules\NumericRule;
use Core\Validation\Rules\PhoneRule;
use Core\Validation\Rules\PositiveRule;
use Core\Validation\Rules\PostalCodeRule;
use Core\Validation\Rules\RegexRule;
use Core\Validation\Rules\RequiredRule;
use Core\Validation\Rules\SameRule;
use Core\Validation\Rules\SizeRule;
use Core\Validation\Rules\StartsWithRule;
use Core\Validation\Rules\StringRule;
use Core\Validation\Rules\StrongPasswordRule;
use Core\Validation\Rules\TimeRule;
use Core\Validation\Rules\TimezoneRule;
use Core\Validation\Rules\UppercaseRule;
use Core\Validation\Rules\UrlRule;
use Core\Validation\Rules\UsernameRule;
use Core\Validation\Rules\UuidRule;
use Core\Validation\Rules\SlugRule;
use InvalidArgumentException;

/**
 * Transforme une définition de règles en objets RuleInterface.
 *
 * Syntaxes acceptées (mélangeables dans un tableau) :
 *
 *   'required|min:5|max:120|username|no_sql|no_html'          // chaîne « pipe »
 *   ['required', 'min:5', new UniqueRule($connection, 'users')] // noms + objets
 *
 * Ajouter une règle personnalisée sans toucher au cœur :
 *
 *   RuleFactory::extend('pair', PairRule::class);                     // class-string
 *   RuleFactory::extend('multiple', fn (?string $p) => new MultipleOfRule((int) $p));
 *
 * Le caractère « | » sépare les règles : une regex qui en contient (alternance)
 * doit donc s'écrire avec la syntaxe tableau et un objet :
 *
 *   ['required', new RegexRule('/^(a|b)$/')]
 */
final class RuleFactory
{
    /** @var array<string, callable(?string): RuleInterface> */
    private static array $factories = [];

    private static bool $booted = false;

    private static bool $strict = false;

    private function __construct()
    {
    }

    /**
     * Par défaut, un nom de règle inconnu est ignoré (comportement historique).
     * En mode strict, il lève une InvalidArgumentException — pratique pour
     * détecter une faute de frappe sur une règle de sécurité ('no_sqll').
     */
    public static function strict(bool $strict = true): void
    {
        self::$strict = $strict;
    }

    /**
     * Enregistre (ou remplace) une règle.
     *
     * @param callable(?string): RuleInterface|class-string<RuleInterface> $factory
     *        Soit une fabrique recevant le paramètre texte (« 5 » pour « min:5 »),
     *        soit le nom d'une classe : instanciée sans argument, ou avec le
     *        paramètre texte si la règle en reçoit un.
     */
    public static function extend(string $name, callable|string $factory): void
    {
        self::boot();

        if (is_string($factory) && !is_callable($factory)) {
            if (!is_subclass_of($factory, RuleInterface::class)) {
                throw new InvalidArgumentException("{$factory} doit implémenter " . RuleInterface::class . '.');
            }

            $class = $factory;
            $factory = static fn(?string $param = null): RuleInterface => $param === null ? new $class() : new $class($param);
        }

        self::$factories[$name] = $factory;
    }

    public static function has(string $name): bool
    {
        self::boot();

        return isset(self::$factories[$name]);
    }

    /**
     * @param array<int|string, RuleInterface|string>|string $rules
     *
     * @return list<RuleInterface>
     */
    public static function parse(array|string $rules): array
    {
        self::boot();

        $items = is_string($rules) ? explode('|', $rules) : $rules;
        $parsed = [];

        foreach ($items as $item) {
            $rule = self::make($item);

            if ($rule !== null) {
                $parsed[] = $rule;
            }
        }

        return $parsed;
    }

    private static function make(RuleInterface|string $definition): ?RuleInterface
    {
        if ($definition instanceof RuleInterface) {
            return $definition;
        }

        $definition = trim($definition);
        if ($definition === '') {
            return null;
        }

        // Limite 2 : « date_format:H:i:s » garde « H:i:s » comme paramètre.
        [$name, $param] = array_pad(explode(':', $definition, 2), 2, null);

        if (isset(self::$factories[$name])) {
            $rule = (self::$factories[$name])($param);

            if (!$rule instanceof RuleInterface) {
                throw new InvalidArgumentException("La fabrique de la règle « {$name} » doit retourner un " . RuleInterface::class . '.');
            }

            return $rule;
        }

        // Compatibilité : nom de classe complet (ancien « new $rule »).
        if ($param === null && class_exists($name) && is_subclass_of($name, RuleInterface::class)) {
            return new $name();
        }

        if (self::$strict) {
            throw new InvalidArgumentException("Règle de validation inconnue : « {$name} ».");
        }

        return null;
    }

    // =========================================================================
    // Enregistrement des règles intégrées
    // =========================================================================

    private static function boot(): void
    {
        if (self::$booted) {
            return;
        }

        self::$booted = true;

        $date = static fn(string $operator): callable => static fn(?string $p): RuleInterface => new DateComparisonRule($operator, self::param('date', $p));
        $number = static fn(string $name, string $operator): callable => static fn(?string $p): RuleInterface => new NumberComparisonRule($operator, self::number($name, $p));

        self::$factories = [
            // ---- Base ----
            'required' => static fn(): RuleInterface => new RequiredRule,
            'default' => static function (?string $p): RuleInterface {
                if ($p === null) {
                    throw new InvalidArgumentException('La règle « default » nécessite une valeur (ex. default:1).');
                }

                return new DefaultRule($p);
            },
            'array' => static fn(): RuleInterface => new ArrayRule(),
            'string' => static fn(): RuleInterface => new StringRule(),
            'boolean' => static fn(): RuleInterface => new BooleanRule(),

            // ---- Taille ----
            'min' => static fn(?string $p): RuleInterface => new MinRule(self::number('min', $p)),
            'max' => static fn(?string $p): RuleInterface => new MaxRule(self::number('max', $p)),
            'between' => static function (?string $p): RuleInterface {
                $parts = explode(',', self::param('between', $p));

                if (count($parts) !== 2) {
                    throw new InvalidArgumentException('La règle « between » attend « min,max ».');
                }

                return new BetweenRule(self::number('between', trim($parts[0])), self::number('between', trim($parts[1])));
            },
            'size' => static fn(?string $p): RuleInterface => new SizeRule(self::number('size', $p)),

            // ---- Comparaison avec un autre champ ----
            'confirm' => static fn(?string $p): RuleInterface => new ConfirmRule(self::param('confirm', $p)),
            'same' => static fn(?string $p): RuleInterface => new SameRule(self::param('same', $p)),
            'different' => static fn(?string $p): RuleInterface => new DifferentRule(self::param('different', $p)),

            // ---- Format ----
            'email' => static fn(): RuleInterface => new EmailRule(),
            'url' => static fn(): RuleInterface => new UrlRule(),
            'regex' => static fn(?string $p): RuleInterface => new RegexRule(self::param('regex', $p)),
            'in' => static fn(?string $p): RuleInterface => new InRule(self::list('in', $p)),
            'not_in' => static fn(?string $p): RuleInterface => new NotInRule(self::list('not_in', $p)),
            'alpha' => static fn(): RuleInterface => new AlphaRule(),
            'alpha_num' => static fn(): RuleInterface => new AlphaNumRule(),
            'alpha_dash' => static fn(): RuleInterface => new AlphaDashRule(),
            'username' => static fn(): RuleInterface => new UsernameRule(),
            'phone' => static fn(): RuleInterface => new PhoneRule(),
            'postal_code' => static fn(): RuleInterface => new PostalCodeRule(),
            'ip' => static fn(): RuleInterface => new IpRule(),
            'ipv4' => static fn(): RuleInterface => new IpRule(4),
            'ipv6' => static fn(): RuleInterface => new IpRule(6),
            'mac' => static fn(): RuleInterface => new MacRule(),
            'json' => static fn(): RuleInterface => new JsonRule(),
            'uuid' => static fn(): RuleInterface => new UuidRule(),
            'distinct' => static fn(): RuleInterface => new DistinctRule(),

            // ---- Dates ----
            'date' => static fn(): RuleInterface => new DateRule(),
            'date_format' => static fn(?string $p): RuleInterface => new DateRule(self::param('date_format', $p)),
            'datetime' => static fn(): RuleInterface => new DateTimeRule(),
            'time' => static fn(): RuleInterface => new TimeRule(),
            'before' => $date('<'),
            'before_or_equal' => $date('<='),
            'after' => $date('>'),
            'after_or_equal' => $date('>='),
            'date_equals' => $date('=='),
            'timezone' => static fn(): RuleInterface => new TimezoneRule(),

            // ---- Numérique ----
            'numeric' => static fn(): RuleInterface => new NumericRule(),
            'integer' => static fn(): RuleInterface => new IntegerRule(),
            'decimal' => static fn(): RuleInterface => new DecimalRule(),
            'positive' => static fn(): RuleInterface => new PositiveRule(),
            'negative' => static fn(): RuleInterface => new NegativeRule(),
            'gt' => $number('gt', '>'),
            'gte' => $number('gte', '>='),
            'lt' => $number('lt', '<'),
            'lte' => $number('lte', '<='),
            'multiple_of' => static fn(?string $p): RuleInterface => new MultipleOfRule(self::number('multiple_of', $p)),

            // ---- Fichiers ----
            'file' => static fn(): RuleInterface => new FileRule(),
            'image' => static fn(): RuleInterface => new ImageRule(),
            'mimes' => static fn(?string $p): RuleInterface => new MimesRule(self::list('mimes', $p)),
            'max_size' => static fn(?string $p): RuleInterface => new MaxSizeRule((int) self::number('max_size', $p)),

            // ---- Contenu ----
            'starts_with' => static fn(?string $p): RuleInterface => new StartsWithRule(self::param('starts_with', $p)),
            'ends_with' => static fn(?string $p): RuleInterface => new EndsWithRule(self::param('ends_with', $p)),
            'contains' => static fn(?string $p): RuleInterface => new ContainsRule(self::param('contains', $p)),
            'lowercase' => static fn(): RuleInterface => new LowercaseRule(),
            'uppercase' => static fn(): RuleInterface => new UppercaseRule(),
            'no_spaces' => static fn(): RuleInterface => new NoSpacesRule(),
            'slug' => static fn(): RuleInterface => new SlugRule(),

            // ---- Sécurité ----
            'no_html' => static fn(): RuleInterface => new NoHtmlRule(),
            'no_sql' => static fn(): RuleInterface => new NoSqlRule(),
            'strong_password' => static fn(): RuleInterface => new StrongPasswordRule(),
        ];
    }

    private static function param(string $rule, ?string $param): string
    {
        if ($param === null || $param === '') {
            throw new InvalidArgumentException("La règle « {$rule} » nécessite un paramètre (ex. {$rule}:valeur).");
        }

        return $param;
    }

    private static function number(string $rule, ?string $param): int|float
    {
        $param = self::param($rule, $param);

        if (!is_numeric($param)) {
            throw new InvalidArgumentException("Le paramètre de la règle « {$rule} » doit être numérique, « {$param} » reçu.");
        }

        return $param + 0;
    }

    /**
     * @return list<string>
     */
    private static function list(string $rule, ?string $param): array
    {
        return array_map('trim', explode(',', self::param($rule, $param)));
    }
}
