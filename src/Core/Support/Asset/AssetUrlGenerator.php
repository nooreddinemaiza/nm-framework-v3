<?php

declare(strict_types=1);

namespace Core\Support\Asset;

use Core\Filesystem\FileInterface;
use Core\Http\Request;

/**
 * Construit les URLs publiques des assets, avec cache-busting.
 *
 * Différences avec l'ancien AssetManager::url() :
 * - Plus de lecture directe de $_SERVER['HTTPS'] / $_SERVER['HTTP_HOST'] : on passe
 *   par le Request::isSecure() et Request::header('Host') du nouveau Core\Http,
 *   ce qui rend la classe testable (on injecte un Request de test) et cohérente
 *   avec le reste du framework.
 * - Le nom de fichier résolu passe d'abord par un AssetManifest optionnel, pour
 *   supporter le cache-busting "à la Vite/Webpack" en plus du simple `?v=mtime`.
 */
final class AssetUrlGenerator
{
    public function __construct(
        private readonly FileInterface $files,
        private readonly ?AssetManifest $manifest = null,
        /** Préfixe de route utilisé par le contrôleur qui sert les assets (voir AssetServer). */
        private readonly string $routePrefix = '/assets',
    ) {}
    public function files(): FileInterface
    {
        return $this->files;
    }
    public function url(Request $request, string $type, string $filename, bool $versioned = true): string
    {
        $resolvedName = $this->manifest?->resolve($type, $filename) ?? $filename;
        $path = sprintf('%s/%s/%s', $this->routePrefix, $type, $resolvedName);

        if ($versioned && ($version = $this->version($type, $resolvedName)) !== null) {
            $path .= "?v={$version}";
        }

        return $this->baseUrl($request) . $path;
    }

    /**
     * Chemin relatif seul (utile quand l'app est servie derrière un proxy/CDN qui
     * gère déjà le domaine, ou pour des tests snapshot indépendants du host).
     */
    public function path(string $type, string $filename, bool $versioned = true): string
    {
        $resolvedName = $this->manifest?->resolve($type, $filename) ?? $filename;
        $path = sprintf('%s/%s/%s', $this->routePrefix, $type, $resolvedName);

        if ($versioned && ($version = $this->version($type, $resolvedName)) !== null) {
            $path .= "?v={$version}";
        }

        return $path;
    }

    private function version(string $type, string $filename): ?string
    {
        if (!$this->files->exists($type, $filename)) {
            return null;
        }

        // Si un manifest est utilisé, le hash est déjà dans le nom de fichier :
        // pas besoin d'ajouter un ?v= redondant.
        if ($this->manifest?->has($type, $filename)) {
            return null;
        }

        $mtime = @filemtime($this->files->getPath($type, $filename));

        return $mtime !== false ? (string) $mtime : null;
    }

    private function baseUrl(Request $request): string
    {
        $scheme = $request->isSecure() ? 'https' : 'http';
        $host   = $request->header('Host') ?? 'localhost';

        return "{$scheme}://{$host}";
    }
}
