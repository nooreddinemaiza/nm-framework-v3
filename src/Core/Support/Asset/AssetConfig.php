<?php

declare(strict_types=1);

namespace Core\Support\Asset;

/**
 * Configuration du service d'assets.
 *
 * Contrairement à l'ancien `AssetManager::$config` (tableau statique mutable,
 * partagé par toute la requête, modifiable à tout moment via `init()`), cette
 * classe est une value object immuable : chaque instance de AssetServer/AssetManager
 * reçoit SA config par injection, ce qui permet par exemple d'avoir deux
 * AssetManager avec des réglages différents (assets publics vs assets admin)
 * dans le même process, sans effet de bord entre eux.
 */
final class AssetConfig
{
    /**
     * @param list<string> $allowedExtensions Extensions autorisées au service HTTP direct
     * @param array<string, string> $mimeTypes Extension => Content-Type
     * @param list<string> $textExtensions Extensions dont le contenu doit être normalisé en UTF-8
     * @param list<string> $compressibleExtensions Extensions compressibles en gzip
     */
    public function __construct(
        public readonly int $cacheMaxAge = 31_536_000, // 1 an
        public readonly bool $enableCompression = true,
        public readonly bool $enableEtag = true,
        public readonly bool $enableRangeRequests = true,
        public readonly int $compressionLevel = 6,
        public readonly int $compressionThreshold = 1024,
        public readonly array $allowedExtensions = [
            'css', 'js', 'json', 'xml', 'txt', 'md',
            'png', 'jpg', 'jpeg', 'gif', 'svg', 'webp', 'avif', 'ico',
            'woff', 'woff2', 'ttf', 'eot', 'otf',
            'mp4', 'webm', 'mp3', 'wav',
        ],
        public readonly array $mimeTypes = [
            'css'  => 'text/css; charset=utf-8',
            'js'   => 'application/javascript; charset=utf-8',
            'json' => 'application/json; charset=utf-8',
            'xml'  => 'application/xml; charset=utf-8',
            'txt'  => 'text/plain; charset=utf-8',
            'md'   => 'text/markdown; charset=utf-8',
            'png'  => 'image/png',
            'jpg'  => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'gif'  => 'image/gif',
            'svg'  => 'image/svg+xml; charset=utf-8',
            'webp' => 'image/webp',
            'avif' => 'image/avif',
            'ico'  => 'image/x-icon',
            'woff'  => 'font/woff',
            'woff2' => 'font/woff2',
            'ttf'   => 'font/ttf',
            'otf'   => 'font/otf',
            'eot'   => 'application/vnd.ms-fontobject',
            'mp4'  => 'video/mp4',
            'webm' => 'video/webm',
            'mp3'  => 'audio/mpeg',
            'wav'  => 'audio/wav',
        ],
        public readonly array $textExtensions = ['css', 'js', 'json', 'xml', 'txt', 'md', 'svg'],
        public readonly array $compressibleExtensions = ['css', 'js', 'json', 'xml', 'txt', 'md', 'svg'],
    ) {
    }

    public static function default(): self
    {
        return new self();
    }

    /**
     * Retourne une nouvelle config avec certains champs remplacés, sans muter l'originale.
     * Remplace l'ancien `AssetManager::init(array $config)`.
     *
     * @param array<string, mixed> $overrides
     */
    public function withOverrides(array $overrides): self
    {
        $current = get_object_vars($this);

        return new self(...array_merge($current, $overrides));
    }

    public function mimeTypeFor(string $extension): ?string
    {
        return $this->mimeTypes[$extension] ?? null;
    }

    public function isAllowedExtension(string $extension): bool
    {
        return in_array($extension, $this->allowedExtensions, true);
    }

    public function isTextExtension(string $extension): bool
    {
        return in_array($extension, $this->textExtensions, true);
    }

    public function isCompressibleExtension(string $extension): bool
    {
        return in_array($extension, $this->compressibleExtensions, true);
    }
}