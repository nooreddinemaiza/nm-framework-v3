<?php

declare(strict_types=1);

namespace Core\Security;

use InvalidArgumentException;
use Stringable;

/**
 * Rôle distinct de Sanitizer (échappement pour affichage sûr) et de Validator
 * (règles pass/fail avec messages d'erreur) : InputFilter convertit une entrée
 * brute et non fiable (ex: $_GET, $_POST) en valeur typée propre, ou null si
 * elle ne correspond pas au type attendu — pas d'exception, pas de message,
 * juste une conversion sûre à utiliser inline.
 */
final class InputFilter
{
    private function __construct()
    {
        // Classe utilitaire statique uniquement.
    }

    public static function int(mixed $value, ?int $default = null): ?int
    {
        if ($value === null || $value === '') {
            return $default;
        }

        $filtered = filter_var($value, FILTER_VALIDATE_INT);

        return $filtered === false ? $default : $filtered;
    }

    public static function float(mixed $value, ?float $default = null): ?float
    {
        if ($value === null || $value === '') {
            return $default;
        }

        $filtered = filter_var($value, FILTER_VALIDATE_FLOAT);

        return $filtered === false ? $default : $filtered;
    }

    public static function bool(mixed $value, ?bool $default = null): ?bool
    {
        if ($value === null || $value === '') {
            return $default;
        }

        $filtered = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        return $filtered ?? $default;
    }

    public static function email(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $filtered = filter_var($value, FILTER_VALIDATE_EMAIL);

        return $filtered === false ? null : $filtered;
    }

    public static function url(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $filtered = filter_var($value, FILTER_VALIDATE_URL);

        return $filtered === false ? null : $filtered;
    }

    public static function ip(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $filtered = filter_var($value, FILTER_VALIDATE_IP);

        return $filtered === false ? null : $filtered;
    }

    public static function string(mixed $value, ?string $default = null): ?string
    {
        if ($value === null) {
            return $default;
        }

        if (!is_scalar($value) && !$value instanceof Stringable) {
            return $default;
        }

        return trim((string) $value);
    }

    /**
     * Ne garde que lettres/chiffres/underscore/tiret — utile pour un slug ou un identifiant.
     */
    public static function alphaDash(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        return preg_replace('/[^A-Za-z0-9_-]/', '', $value);
    }

    /**
     * Ne garde que les chiffres (ex: nettoyer un numéro de téléphone saisi librement).
     */
    public static function digits(mixed $value): ?string
    {
        if (!is_string($value) && !is_int($value)) {
            return null;
        }

        $filtered = preg_replace('/\D/', '', (string) $value);

        return $filtered === '' ? null : $filtered;
    }

    /**
     * Applique un filtre nommé à chaque clé d'un tableau source, pratique pour
     * nettoyer plusieurs champs de $request->all() d'un coup.
     *
     * @param array<string, mixed> $data
     * @param array<string, string> $filters Clé => nom du filtre ('int', 'email', 'string'...).
     * @return array<string, mixed>
     */
    public static function only(array $data, array $filters): array
    {
        $result = [];

        foreach ($filters as $key => $filterName) {
            $result[$key] = self::apply($data[$key] ?? null, $filterName);
        }

        return $result;
    }

    private static function apply(mixed $value, string $filterName): mixed
    {
        return match ($filterName) {
            'int'        => self::int($value),
            'float'      => self::float($value),
            'bool'       => self::bool($value),
            'email'      => self::email($value),
            'url'        => self::url($value),
            'ip'         => self::ip($value),
            'string'     => self::string($value),
            'alpha_dash' => self::alphaDash($value),
            'digits'     => self::digits($value),
            default      => throw new InvalidArgumentException("Filtre inconnu : [{$filterName}]."),
        };
    }
}