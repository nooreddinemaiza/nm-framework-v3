<?php

declare(strict_types=1);

namespace Core\Support\Asset;

use Core\Filesystem\FileInterface;

/**
 * Résout un nom logique d'asset (ex: "app.css") vers son nom réel généré par un
 * build tool (ex: "app.a1b2c3d4.css"), via un manifest.json produit au build.
 *
 * C'est la brique qui rend le système "évolutif" : en développement, le
 * versioning par mtime (AssetUrlGenerator) suffit ; en production, si un pipeline
 * de build (Vite, esbuild, Mix...) génère un manifest, il est automatiquement
 * utilisé sans qu'aucun code de vue n'ait à changer.
 *
 * Format attendu du manifest.json :
 * {
 *   "css": { "app.css": "app.a1b2c3d4.css" },
 *   "js":  { "app.js":  "app.9f8e7d6c.js" }
 * }
 */
final class AssetManifest
{
    private bool $loaded = false;

    /** @var array<string, array<string, string>> */
    private array $map = [];

    public function __construct(
        private readonly FileInterface $files,
        private readonly string $manifestType = 'assets',
        private readonly string $manifestName = 'manifest.json',
    ) {
    }

    public function resolve(string $type, string $logicalName): string
    {
        $this->load();

        return $this->map[$type][$logicalName] ?? $logicalName;
    }

    public function has(string $type, string $logicalName): bool
    {
        $this->load();

        return isset($this->map[$type][$logicalName]);
    }

    private function load(): void
    {
        if ($this->loaded) {
            return;
        }

        $this->loaded = true;

        if (!$this->files->exists($this->manifestType, $this->manifestName)) {
            return;
        }

        $decoded = json_decode($this->files->read($this->manifestType, $this->manifestName), true);
        $this->map = is_array($decoded) ? $decoded : [];
    }
}