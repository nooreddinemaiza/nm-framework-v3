<?php

declare(strict_types=1);

namespace Core\Routing;

use LogicException;
use RuntimeException;

/**
 * Cache de routes : un fichier PHP statique (return [...]) lu via OPcache,
 * sans parsing de fichiers de routes, sans closures et sans recompilation des regex.
 *
 * Le fichier est exécuté au chargement : il ne doit être écrit que par l'application
 * et stocké dans un dossier non accessible en écriture au serveur web (ex: storage/cache).
 * Après toute modification des routes, régénérer (ou supprimer) le cache.
 */
final class RouteCache
{
    /** Incrémenter si le format change : un cache d'une autre version est ignoré. */
    private const VERSION = 2;

    /**
     * @throws LogicException Noms dupliqués ou routes non cachables (toutes listées).
     * @throws RuntimeException Écriture impossible.
     */
    public static function dump(RouteCollection $routes, string $path): void
    {
        $routes->assertUniqueNames();

        $problems = [];

        // Routes écrites dans l'ordre de priorité : le chargement n'a plus à trier (coût runtime nul).
        $ordered = $routes->sortedRoutes();

        foreach ([...$ordered, ...$routes->getFallbacks()] as $route) {
            array_push($problems, ...$route->getCacheProblems());
        }

        if ($problems !== []) {
            throw new LogicException(
                "Routes non cachables :\n - " . implode("\n - ", $problems)
            );
        }

        $payload = [
            'version' => self::VERSION,
            'sorted' => true,
            'routes' => array_map(static fn (Route $r): array => $r->toArray(), $ordered),
            'fallbacks' => array_map(static fn (Route $r): array => $r->toArray(), $routes->getFallbacks()),
        ];

        $code = "<?php\n\n// Fichier généré automatiquement. Ne pas modifier.\nreturn "
            . var_export($payload, true) . ";\n";

        $directory = dirname($path);

        if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new RuntimeException("Impossible de créer le dossier de cache [{$directory}].");
        }

        // Écriture atomique : un lecteur concurrent ne voit jamais un fichier à moitié écrit.
        $tmp = tempnam($directory, 'routes');

        if ($tmp === false || file_put_contents($tmp, $code, LOCK_EX) === false) {
            throw new RuntimeException("Impossible d'écrire le cache de routes dans [{$directory}].");
        }

        chmod($tmp, 0644);

        if (!rename($tmp, $path)) {
            @unlink($tmp);

            throw new RuntimeException("Impossible de finaliser le cache de routes [{$path}].");
        }

        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($path, true);
        }
    }

    /**
     * @return array{routes: list<Route>, fallbacks: list<Route>, sorted: bool}|null null si absent, illisible ou d'une autre version.
     */
    public static function load(string $path): ?array
    {
        if (!is_file($path)) {
            return null;
        }

        try {
            $data = (static fn (): mixed => require $path)();
        } catch (\Throwable $e) {
            // ParseError, mais aussi tout Error levé par un fichier tronqué ou corrompu.
            error_log('[Router] Cache de routes illisible : ' . $e->getMessage());

            return null;
        }

        if (!is_array($data) || ($data['version'] ?? null) !== self::VERSION) {
            return null;
        }

        try {
            return [
                'routes' => array_map(Route::fromArray(...), $data['routes'] ?? []),
                'fallbacks' => array_map(Route::fromArray(...), $data['fallbacks'] ?? []),
                'sorted' => ($data['sorted'] ?? false) === true,
            ];
        } catch (\Throwable $e) {
            // Cache corrompu (clé absente, mauvais type → TypeError…) : on retombe sur la déclaration normale.
            error_log('[Router] Cache de routes ignoré : ' . $e->getMessage());

            return null;
        }
    }

    public static function clear(string $path): bool
    {
        if (!is_file($path)) {
            return false;
        }

        $deleted = unlink($path);

        if ($deleted && function_exists('opcache_invalidate')) {
            @opcache_invalidate($path, true);
        }

        return $deleted;
    }
}