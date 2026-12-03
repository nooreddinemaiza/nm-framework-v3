<?php

declare(strict_types=1);

namespace Core\Config;

/**
 * Utilitaire statique volontairement : $_ENV, $_SERVER et putenv() sont par nature
 * un état global du process PHP, pas quelque chose qu'on peut raisonnablement
 * encapsuler dans une instance sans mentir sur sa vraie portée.
 */
final class Env
{
    private static bool $loaded = false;

    private function __construct()
    {
        // Classe statique uniquement.
    }

    /**
     * Charge un fichier .env s'il existe. Silencieux si absent : le framework doit
     * fonctionner sans .env (ex: variables déjà injectées par l'environnement de prod).
     *
     * Ne JAMAIS écraser une variable déjà présente dans le vrai environnement système :
     * le fichier .env ne sert que de valeur par défaut pour le développement local.
     */
    public static function load(string $path): void
    {
        if (!is_file($path)) {
            return;
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

        if ($lines === false) {
            return;
        }

        foreach ($lines as $line) {
            self::loadLine($line);
        }

        self::$loaded = true;
    }

    private static function loadLine(string $line): void
    {
        $line = trim($line);

        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            return;
        }

        [$key, $rawValue] = explode('=', $line, 2);
        $key   = trim($key);
        $value = self::stripQuotes(trim($rawValue));

        if ($key === '' || getenv($key) !== false || isset($_ENV[$key])) {
            return;
        }

        putenv("{$key}={$value}");
        $_ENV[$key]    = $value;
        $_SERVER[$key] = $value;
    }

    private static function stripQuotes(string $value): string
    {
        if (strlen($value) < 2) {
            return $value;
        }

        $first = $value[0];
        $last  = $value[-1];

        if (($first === '"' && $last === '"') || ($first === "'" && $last === "'")) {
            return substr($value, 1, -1);
        }

        return $value;
    }

    /**
     * Lit une variable d'environnement, avec cast des conventions courantes
     * (true/false/null/empty), comme le fait vlucas/phpdotenv.
     */
    public static function get(string $key, mixed $default = null): mixed
    {
        $value = $_ENV[$key] ?? getenv($key);

        if ($value === false || $value === null) {
            return $default;
        }

        return self::castValue((string) $value);
    }

    public static function has(string $key): bool
    {
        return isset($_ENV[$key]) || getenv($key) !== false;
    }

    public static function isLoaded(): bool
    {
        return self::$loaded;
    }

    private static function castValue(string $value): string|bool|null
    {
        return match (strtolower($value)) {
            'true', '(true)'   => true,
            'false', '(false)' => false,
            'null', '(null)'   => null,
            'empty', '(empty)' => '',
            default             => $value,
        };
    }
}