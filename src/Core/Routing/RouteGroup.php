<?php

declare(strict_types=1);

namespace Core\Routing;

use Closure;
use Core\Middleware\MiddlewareInterface;
use InvalidArgumentException;

/**
 * Attributs d'un groupe de routes (objet-valeur immuable) et règles de fusion
 * pour les groupes imbriqués.
 *
 * Clés acceptées par fromArray() : prefix, name (ou as), domain, middleware,
 * withoutMiddleware (ou without_middleware), where, defaults, controller.
 * Toute autre clé lève une exception : une faute de frappe comme 'midleware'
 * ne doit jamais retirer silencieusement une protection (auth, throttle…).
 */
final class RouteGroup
{
    private const ALLOWED_KEYS = [
        'prefix', 'name', 'as', 'domain', 'middleware',
        'withoutMiddleware', 'without_middleware', 'where', 'defaults', 'controller',
    ];

    /**
     * @param list<MiddlewareInterface|Closure|string> $middleware
     * @param list<string> $withoutMiddleware
     * @param array<string, string> $wheres
     * @param array<string, scalar> $defaults
     */
    public function __construct(
        public readonly string $prefix = '',
        public readonly string $namePrefix = '',
        public readonly ?string $domain = null,
        public readonly array $middleware = [],
        public readonly array $withoutMiddleware = [],
        public readonly array $wheres = [],
        public readonly array $defaults = [],
        public readonly ?string $controller = null,
    ) {
    }

    /**
     * @param array<string, mixed> $attributes
     *
     * @throws InvalidArgumentException Clé inconnue.
     */
    public static function fromArray(array $attributes): self
    {
        $unknown = array_diff(array_map('strval', array_keys($attributes)), self::ALLOWED_KEYS);

        if ($unknown !== []) {
            throw new InvalidArgumentException(sprintf(
                'Attribut(s) de groupe inconnu(s) : %s. Attributs autorisés : %s.',
                implode(', ', $unknown),
                implode(', ', self::ALLOWED_KEYS)
            ));
        }

        $without = $attributes['withoutMiddleware'] ?? $attributes['without_middleware'] ?? [];

        return new self(
            prefix: self::normalizePrefix((string) ($attributes['prefix'] ?? '')),
            namePrefix: (string) ($attributes['name'] ?? $attributes['as'] ?? ''),
            domain: isset($attributes['domain']) ? strtolower((string) $attributes['domain']) : null,
            middleware: self::toList($attributes['middleware'] ?? []),
            withoutMiddleware: self::toList($without),
            wheres: self::normalizeWheres($attributes['where'] ?? []),
            defaults: (array) ($attributes['defaults'] ?? []),
            controller: isset($attributes['controller']) ? (string) $attributes['controller'] : null,
        );
    }

    /**
     * Fusionne un groupe enfant dans ce groupe parent :
     *  - prefix / name : concaténés ;
     *  - domain / controller : l'enfant l'emporte s'il est défini ;
     *  - middleware : parent puis enfant, sans doublons ;
     *  - withoutMiddleware : cumulés ;
     *  - where / defaults : fusionnés, l'enfant l'emporte.
     */
    public function merge(self $child): self
    {
        return new self(
            prefix: $this->prefix . $child->prefix,
            namePrefix: $this->namePrefix . $child->namePrefix,
            domain: $child->domain ?? $this->domain,
            middleware: self::unique([...$this->middleware, ...$child->middleware]),
            withoutMiddleware: array_values(array_unique([...$this->withoutMiddleware, ...$child->withoutMiddleware])),
            wheres: [...$this->wheres, ...$child->wheres],
            defaults: [...$this->defaults, ...$child->defaults],
            controller: $child->controller ?? $this->controller,
        );
    }

    /**
     * Avec ->controller(PostController::class), une action 'index' devient
     * [PostController::class, 'index']. Les FQCN, 'Classe@methode' et closures restent intacts.
     */
    public function resolveAction(Closure|string|array $action): Closure|string|array
    {
        if (
            $this->controller !== null
            && is_string($action)
            && !str_contains($action, '\\')
            && !str_contains($action, '@')
            && !str_contains($action, '::')
        ) {
            return [$this->controller, $action];
        }

        return $action;
    }

    private static function normalizePrefix(string $prefix): string
    {
        $prefix = trim((string) preg_replace('#/{2,}#', '/', $prefix), '/');

        return $prefix === '' ? '' : '/' . $prefix;
    }

    /**
     * Exige des paires 'paramètre' => 'regex' : une liste ['channel', 'motif'] serait sinon indexée
     * 0, 1 et ses contraintes ignorées sans erreur.
     *
     * @return array<string, string>
     */
    private static function normalizeWheres(mixed $wheres): array
    {
        if (!is_array($wheres)) {
            throw new InvalidArgumentException("L'attribut de groupe [where] doit être un tableau 'paramètre' => 'regex'.");
        }

        foreach ($wheres as $param => $regex) {
            if (!is_string($param) || !is_string($regex) || $regex === '') {
                throw new InvalidArgumentException(
                    "L'attribut de groupe [where] attend des paires 'paramètre' => 'regex' (entrée invalide : [{$param}])."
                );
            }
        }

        return $wheres;
    }

    /**
     * @return list<MiddlewareInterface|Closure|string>
     */
    private static function toList(mixed $value): array
    {
        $list = is_array($value) ? array_values($value) : [$value];

        foreach ($list as $item) {
            if (!$item instanceof MiddlewareInterface && !$item instanceof Closure && !is_string($item)) {
                throw new InvalidArgumentException(sprintf(
                    'Middleware invalide (%s) : attendu une chaîne, une Closure ou un MiddlewareInterface.',
                    get_debug_type($item)
                ));
            }
        }

        return $list;
    }

    /**
     * @param list<MiddlewareInterface|Closure|string> $middleware
     * @return list<MiddlewareInterface|Closure|string>
     */
    private static function unique(array $middleware): array
    {
        $seen = [];
        $result = [];

        foreach ($middleware as $item) {
            if (is_string($item)) {
                if (isset($seen[$item])) {
                    continue;
                }

                $seen[$item] = true;
            }

            $result[] = $item;
        }

        return $result;
    }
}