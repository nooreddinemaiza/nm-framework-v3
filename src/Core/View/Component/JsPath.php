<?php

declare(strict_types=1);

namespace Core\View\Component;

/**
 * Chemins JS sûrs, partagés par Pagination et Table.
 *
 * Un nom de clé/méthode de store est parfois injecté dans du JS généré
 * (Alpine.store(x).clé). On accepte un identifiant ('total') ou un chemin
 * pointé ('metaData.total'), validé strictement ; sinon on retombe sur la
 * valeur par défaut plutôt que de produire du JS cassé ou injectable.
 */
final class JsPath
{
    private const PATTERN = '/^[A-Za-z_$][A-Za-z0-9_$]*(\.[A-Za-z_$][A-Za-z0-9_$]*)*$/';

    private function __construct()
    {
    }

    /** Valide un chemin ; repli sur $default si invalide ou vide. */
    public static function sanitize(mixed $value, string $default): string
    {
        return is_string($value) && preg_match(self::PATTERN, $value) === 1 ? $value : $default;
    }

    /** Idem, mais renvoie null (au lieu d'une valeur par défaut) si invalide. */
    public static function sanitizeOrNull(mixed $value): ?string
    {
        return is_string($value) && preg_match(self::PATTERN, $value) === 1 ? $value : null;
    }

    /** "metaData.total" => "?.metaData?.total" (lecture sûre si le store n'est pas initialisé). */
    public static function read(string $path): string
    {
        return '?.' . str_replace('.', '?.', $path);
    }
}