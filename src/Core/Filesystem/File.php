<?php

namespace Core\Filesystem;

use Core\Config\Config;
use Core\Container\ContainerInterface;
use Core\Logging\LoggerInterface;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * File - Gestionnaire de fichiers moderne et évolutif
 *
 * @package Core\Filesystem
 */
class File implements FileInterface
{
    private string $basePath;
    private array $paths = [];
    private array $cache = [];
    private bool $cacheEnabled = true;
    private int $defaultChunkSize = 8192;
    private array $reservedTypes = [];
    private ?ContainerInterface $container = null;
    private ?Config $config = null;
    private ?LoggerInterface $logger;

    public function __construct(
        string $basePath,
        array|Config|null $paths = null,
        ?LoggerInterface $logger = null,
        ?ContainerInterface $container = null
    ) {
        $realBase = realpath($basePath);
        if ($realBase === false) {
            throw new InvalidArgumentException("Le chemin de base n'existe pas : {$basePath}");
        }

        $this->basePath = rtrim($realBase, '/\\');
        $this->logger = $logger;
        $this->container = $container;
        $this->config = $paths instanceof Config ? $paths : null;

        $this->loadPaths($paths);
    }

    /**
     * Retourne une nouvelle instance avec un logger différent (immutabilité douce).
     */
    public function withLogger(?LoggerInterface $logger): self
    {
        $clone = clone $this;
        $clone->logger = $logger;
        return $clone;
    }

    public function getLogger(): ?LoggerInterface
    {
        return $this->logger;
    }

    private function loadPaths(array|Config|null $paths): void
    {
        if ($paths instanceof Config) {
            $this->paths = $paths->get('filesystem.paths', []);
            $this->cacheEnabled = $paths->get('filesystem.cache_enabled', true);
            $this->defaultChunkSize = $paths->get('filesystem.chunk_size', 8192);
            $this->reservedTypes = $paths->get('filesystem.reserved_types', []);
        } elseif (is_array($paths)) {
            $this->paths = $paths['paths'] ?? $paths;
            $this->cacheEnabled = $paths['cache_enabled'] ?? true;
            $this->defaultChunkSize = $paths['chunk_size'] ?? 8192;
            $this->reservedTypes = $paths['reserved_types'] ?? [];
        } elseif ($this->container && $this->container->has('config')) {
            $config = $this->container->get('config');
            if ($config instanceof Config) {
                $this->paths = $config->get('filesystem.paths', []);
                $this->cacheEnabled = $config->get('filesystem.cache_enabled', true);
                $this->defaultChunkSize = $config->get('filesystem.chunk_size', 8192);
                $this->reservedTypes = $config->get('filesystem.reserved_types', []);
            }
        }

        $this->validatePaths();
    }

    private function validatePaths(): void
    {
        foreach ($this->paths as $type => $path) {
            $this->paths[$type] = $this->normalizePath($path);
        }
    }

    private function normalizePath(string $path): string
    {
        $path = $this->relativeToBasePath($path);

        // Remplacer les séparateurs Windows/Unix par le séparateur du système
        $path = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path);

        // Nettoyer les séparateurs multiples en utilisant explode/implode
        $parts = explode(DIRECTORY_SEPARATOR, $path);
        $parts = array_filter($parts, fn($part) => $part !== '');
        $path = implode(DIRECTORY_SEPARATOR, $parts);

        if ($path !== '' && !str_ends_with($path, DIRECTORY_SEPARATOR)) {
            $path .= DIRECTORY_SEPARATOR;
        }

        return $path;
    }

    private function relativeToBasePath(string $path): string
    {
        $normalized = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path);
        $absolute = DIRECTORY_SEPARATOR === '\\'
            ? preg_match('/^[A-Za-z]:\\\\|^\\\\\\\\/', $normalized) === 1
            : str_starts_with($normalized, DIRECTORY_SEPARATOR);
        if (!$absolute) {
            return $path;
        }

        $realPath = realpath($path);
        if ($realPath === false) {
            throw new InvalidArgumentException("Le chemin absolu n’existe pas : {$path}");
        }

        $basePrefix = rtrim($this->basePath, '/\\') . DIRECTORY_SEPARATOR;
        $isWithinBase = DIRECTORY_SEPARATOR === '\\'
            ? strncasecmp($realPath . DIRECTORY_SEPARATOR, $basePrefix, strlen($basePrefix)) === 0
            : str_starts_with($realPath . DIRECTORY_SEPARATOR, $basePrefix);
        if (!$isWithinBase && $realPath !== $this->basePath) {
            throw new InvalidArgumentException("Le chemin absolu doit rester dans le répertoire de base : {$path}");
        }
        if ($realPath === $this->basePath) {
            return '';
        }

        return substr($realPath, strlen($basePrefix));
    }

    public function setPath(string $type, string $path): self
    {
        if (in_array($type, $this->reservedTypes, true)) {
            throw new InvalidArgumentException("Le type '{$type}' est réservé et ne peut pas être modifié");
        }

        $this->paths[$type] = $this->normalizePath($path);
        return $this;
    }

    public function getPath(string $type, string $name = ''): string
    {
        return $this->resolvePath($type, $name);
    }

    public function getDirectoryPath(string $type): string
    {
        return $this->resolvePath($type, '');
    }

    /**
     * Résout et sécurise un chemin (type + nom) sans exiger que le fichier existe déjà.
     *
     * Contrairement à realpath(), fonctionne pour les fichiers pas encore créés
     * (écriture dans un nouveau sous-dossier par exemple).
     */
    private function resolvePath(string $type, string $name): string
    {
        if (!isset($this->paths[$type])) {
            throw new InvalidArgumentException("Type de chemin non défini : {$type}");
        }

        $relative = $this->paths[$type] . ltrim($name, '/\\');
        $absolute = $this->basePath . DIRECTORY_SEPARATOR . $relative;

        return $this->canonicalize($absolute);
    }

    /**
     * Canonicalise un chemin (résout '.' et '..') et vérifie qu'il reste
     * dans les limites du basePath, sans dépendre de l'existence du fichier.
     */
    private function canonicalize(string $path): string
    {
        $path = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path);
        $root = DIRECTORY_SEPARATOR;

        if (DIRECTORY_SEPARATOR === '\\') {
            if (preg_match('/^[A-Za-z]:\\\\/', $path, $matches) === 1) {
                $root = $matches[0];
                $path = substr($path, strlen($root));
            } elseif (str_starts_with($path, '\\\\')) {
                $parts = array_values(array_filter(
                    explode(DIRECTORY_SEPARATOR, ltrim($path, DIRECTORY_SEPARATOR)),
                    static fn(string $segment): bool => $segment !== ''
                ));
                if (count($parts) >= 2) {
                    $root = DIRECTORY_SEPARATOR . DIRECTORY_SEPARATOR . $parts[0] . DIRECTORY_SEPARATOR . $parts[1] . DIRECTORY_SEPARATOR;
                    $path = implode(DIRECTORY_SEPARATOR, array_slice($parts, 2));
                }
            }
        }

        $segments = array_filter(
            explode(DIRECTORY_SEPARATOR, $path),
            static fn(string $s): bool => $s !== '' && $s !== '.'
        );

        $resolved = [];
        foreach ($segments as $segment) {
            if ($segment === '..') {
                array_pop($resolved);
                continue;
            }
            $resolved[] = $segment;
        }

        $canonical = $root . implode(DIRECTORY_SEPARATOR, $resolved);
        $basePrefix = rtrim($this->basePath, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        $canonicalPrefix = rtrim($canonical, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        $isWithinBase = DIRECTORY_SEPARATOR === '\\'
            ? strncasecmp($canonicalPrefix, $basePrefix, strlen($basePrefix)) === 0
            : str_starts_with($canonicalPrefix, $basePrefix);

        if (!$isWithinBase) {
            $this->logger?->warning("Tentative d'accès à un chemin hors du répertoire de base", [
                'path' => $path,
                'base' => $this->basePath,
            ]);
            throw new RuntimeException("Accès au chemin non autorisé : {$path}");
        }

        return $canonical;
    }

    public function hasPath(string $type, bool $setNewPath = false): bool
    {
        if (isset($this->paths[$type])) {
            return true;
        }

        if ($setNewPath) {
            $this->setPath($type, '');
            return true;
        }

        return false;
    }

    public function getPaths(): array
    {
        return $this->paths;
    }

    public function reserveType(string $type): self
    {
        if (!in_array($type, $this->reservedTypes, true)) {
            $this->reservedTypes[] = $type;
        }
        return $this;
    }

    // ============================================
    // OPÉRATIONS SUR LES FICHIERS
    // ============================================

    public function exists(string $type, string $name): bool
    {
        try {
            return file_exists($this->getPath($type, $name));
        } catch (Throwable $e) {
            $this->logger?->debug("Erreur lors de la vérification d'existence", [
                'type' => $type,
                'name' => $name,
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }

    public function read(string $type, string $name): string
    {
        $path = $this->getPath($type, $name);

        if (!is_readable($path)) {
            $this->logger?->error("Fichier non lisible", ['path' => $path]);
            throw new RuntimeException("Fichier non lisible : {$name}");
        }

        $content = file_get_contents($path);

        if ($content === false) {
            $this->logger?->error("Échec de lecture du fichier", ['path' => $path]);
            throw new RuntimeException("Erreur lors de la lecture du fichier : {$name}");
        }

        return $content;
    }

    public function readStream(string $type, string $name, callable $callback, ?int $chunkSize = null): bool
    {
        $path = $this->getPath($type, $name);
        $chunkSize = $chunkSize ?? $this->defaultChunkSize;

        if (!is_readable($path)) {
            throw new RuntimeException("Fichier non lisible : {$name}");
        }

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException("Impossible d'ouvrir le fichier : {$name}");
        }

        try {
            while (!feof($handle)) {
                $chunk = fread($handle, $chunkSize);
                if ($chunk === false) {
                    throw new RuntimeException("Erreur lors de la lecture du fichier");
                }
                $callback($chunk);
            }
            return true;
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
        }
    }

    public function write(string $type, string $name, string $content, bool $append = false): bool
    {
        $path = $this->getPath($type, $name);
        $this->ensureDirectory(dirname($path));

        $flags = $append ? FILE_APPEND | LOCK_EX : LOCK_EX;
        $result = file_put_contents($path, $content, $flags);

        if ($result === false) {
            $this->logger?->error("Échec d'écriture", ['path' => $path]);
            throw new RuntimeException("Impossible d'écrire dans le fichier : {$name}");
        }

        $this->clearCache($type, $name);
        $this->logger?->debug("Fichier écrit", ['type' => $type, 'name' => $name, 'append' => $append]);
        return true;
    }

    public function writeStream(string $type, string $name, $content, bool $append = false, ?int $chunkSize = null): bool
    {
        $path = $this->getPath($type, $name);
        $chunkSize = $chunkSize ?? $this->defaultChunkSize;
        $this->ensureDirectory(dirname($path));

        $flags = $append ? 'ab' : 'wb';
        $handle = fopen($path, $flags);

        if ($handle === false) {
            throw new RuntimeException("Impossible d'écrire dans le fichier : {$name}");
        }

        try {
            if (is_resource($content)) {
                while (!feof($content)) {
                    $chunk = fread($content, $chunkSize);
                    if ($chunk === false) {
                        throw new RuntimeException("Erreur lors de la lecture du flux source");
                    }
                    if (fwrite($handle, $chunk) === false) {
                        throw new RuntimeException("Erreur lors de l'écriture du fichier");
                    }
                }
            } elseif (is_string($content)) {
                $length = strlen($content);
                for ($offset = 0; $offset < $length; $offset += $chunkSize) {
                    $chunk = substr($content, $offset, $chunkSize);
                    if (fwrite($handle, $chunk) === false) {
                        throw new RuntimeException("Erreur lors de l'écriture du fichier");
                    }
                }
            } elseif ($content !== null) {
                throw new InvalidArgumentException("Le contenu doit être une chaîne, une ressource ou null");
            }

            $this->clearCache($type, $name);
            return true;
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
        }
    }

    public function delete(string $type, string $name): bool
    {
        $path = $this->getPath($type, $name);

        if (!file_exists($path)) {
            return false;
        }

        if (!unlink($path)) {
            $this->logger?->error("Échec de suppression", ['path' => $path]);
            throw new RuntimeException("Impossible de supprimer le fichier : {$name}");
        }

        $this->clearCache($type, $name);
        $this->logger?->debug("Fichier supprimé", ['type' => $type, 'name' => $name]);
        return true;
    }

    public function copy(string $sourceType, string $sourceName, string $destType, string $destName): bool
    {
        $sourcePath = $this->getPath($sourceType, $sourceName);
        $destPath = $this->getPath($destType, $destName);

        if (!file_exists($sourcePath)) {
            throw new RuntimeException("Fichier source introuvable : {$sourceName}");
        }

        $this->ensureDirectory(dirname($destPath));

        if (!copy($sourcePath, $destPath)) {
            $this->logger?->error("Échec de copie", ['from' => $sourcePath, 'to' => $destPath]);
            throw new RuntimeException("Impossible de copier le fichier : {$sourceName} -> {$destName}");
        }

        return true;
    }

    public function copyStream(string $sourceType, string $sourceName, string $destType, string $destName, ?int $chunkSize = null): bool
    {
        $sourcePath = $this->getPath($sourceType, $sourceName);
        $destPath = $this->getPath($destType, $destName);
        $chunkSize = $chunkSize ?? $this->defaultChunkSize;

        if (!is_readable($sourcePath)) {
            throw new RuntimeException("Fichier source non lisible : {$sourceName}");
        }

        $this->ensureDirectory(dirname($destPath));

        $source = fopen($sourcePath, 'rb');
        if ($source === false) {
            throw new RuntimeException("Impossible d'ouvrir le fichier source : {$sourceName}");
        }

        $dest = fopen($destPath, 'wb');
        if ($dest === false) {
            fclose($source);
            throw new RuntimeException("Impossible de créer le fichier destination : {$destName}");
        }

        try {
            while (!feof($source)) {
                $chunk = fread($source, $chunkSize);
                if ($chunk === false) {
                    throw new RuntimeException("Erreur lors de la lecture du fichier source");
                }
                if (fwrite($dest, $chunk) === false) {
                    throw new RuntimeException("Erreur lors de l'écriture du fichier destination");
                }
            }
            return true;
        } finally {
            if (is_resource($source)) {
                fclose($source);
            }
            if (is_resource($dest)) {
                fclose($dest);
            }
        }
    }

    public function move(string $sourceType, string $sourceName, string $destType, string $destName): bool
    {
        $sourcePath = $this->getPath($sourceType, $sourceName);
        $destPath = $this->getPath($destType, $destName);

        if (!file_exists($sourcePath)) {
            throw new RuntimeException("Fichier source introuvable : {$sourceName}");
        }

        $this->ensureDirectory(dirname($destPath));

        if (!rename($sourcePath, $destPath)) {
            $this->logger?->error("Échec du déplacement", ['from' => $sourcePath, 'to' => $destPath]);
            throw new RuntimeException("Impossible de déplacer le fichier : {$sourceName} -> {$destName}");
        }

        $this->clearCache($sourceType, $sourceName);
        $this->logger?->debug("Fichier déplacé", ['from' => $sourceName, 'to' => $destName]);
        return true;
    }

    public function rename(string $type, string $oldName, string $newName): bool
    {
        $oldPath = $this->getPath($type, $oldName);
        $newPath = $this->getPath($type, $newName);

        if (!file_exists($oldPath)) {
            throw new RuntimeException("Fichier source introuvable : {$oldName}");
        }

        $this->ensureDirectory(dirname($newPath));

        if (!rename($oldPath, $newPath)) {
            throw new RuntimeException("Impossible de renommer le fichier : {$oldName} -> {$newName}");
        }

        $this->clearCache($type, $oldName);
        return true;
    }

    public function getInfo(string $type, string $name): array
    {
        $path = $this->getPath($type, $name);

        if (!file_exists($path)) {
            throw new RuntimeException("Fichier introuvable : {$name}");
        }

        return [
            'name' => basename($path),
            'path' => $path,
            'size' => filesize($path),
            'extension' => pathinfo($path, PATHINFO_EXTENSION),
            'mime_type' => mime_content_type($path) ?: 'unknown',
            'modified' => filemtime($path),
            'created' => filectime($path),
            'is_readable' => is_readable($path),
            'is_writable' => is_writable($path),
            'is_executable' => is_executable($path),
            'permissions' => substr(sprintf('%o', fileperms($path)), -4),
        ];
    }

    // ============================================
    // OPÉRATIONS SUR LES RÉPERTOIRES
    // ============================================

    public function createDirectory(string $type, string $name = '', int $permissions = 0755): bool
    {
        $path = empty($name) ? $this->getDirectoryPath($type) : $this->getPath($type, $name);

        if (is_dir($path)) {
            return true;
        }

        if (!mkdir($path, $permissions, true) && !is_dir($path)) {
            throw new RuntimeException("Impossible de créer le répertoire : {$path}");
        }

        return true;
    }

    public function deleteDirectory(string $type, string $name = '', bool $recursive = false): bool
    {
        $path = empty($name) ? $this->getDirectoryPath($type) : $this->getPath($type, $name);

        if (!is_dir($path)) {
            return false;
        }

        if ($recursive) {
            $items = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($path, \RecursiveDirectoryIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST
            );

            foreach ($items as $item) {
                if ($item->isDir()) {
                    rmdir($item->getRealPath());
                } else {
                    unlink($item->getRealPath());
                }
            }
        }

        if (!rmdir($path)) {
            throw new RuntimeException("Impossible de supprimer le répertoire : {$path}");
        }

        return true;
    }

    public function listFiles(string $type, string $pattern = '*', bool $fullPath = false): array
    {
        $dirPath = $this->getDirectoryPath($type);

        if (!is_dir($dirPath)) {
            return [];
        }

        $separator = str_ends_with($dirPath, DIRECTORY_SEPARATOR) ? '' : DIRECTORY_SEPARATOR;
        $files = glob($dirPath . $separator . $pattern);
        $files = array_filter($files, 'is_file');

        if (!$fullPath) {
            $files = array_map('basename', $files);
        }

        return array_values($files);
    }

    public function listDirectories(string $type, bool $fullPath = false): array
    {
        $dirPath = $this->getDirectoryPath($type);

        if (!is_dir($dirPath)) {
            return [];
        }
        $separator = str_ends_with($dirPath, DIRECTORY_SEPARATOR) ? '' : DIRECTORY_SEPARATOR;
        $items = glob($dirPath . $separator . '*', GLOB_ONLYDIR);

        if (!$fullPath) {
            $items = array_map('basename', $items);
        }

        return array_values($items);
    }

    public function isDirectoryEmpty(string $type, string $name = ''): bool
    {
        $path = empty($name) ? $this->getDirectoryPath($type) : $this->getPath($type, $name);

        if (!is_dir($path)) {
            throw new RuntimeException("Le chemin n'est pas un répertoire : {$path}");
        }

        return count(scandir($path)) <= 2;
    }

    public function ensureDirectory(string $path, int $permissions = 0755): void
    {
        if (is_dir($path)) {
            return;
        }

        if (!mkdir($path, $permissions, true) && !is_dir($path)) {
            $this->logger?->error("Impossible de créer le répertoire", ['path' => $path]);
            throw new RuntimeException("Impossible de créer le répertoire : {$path}");
        }
    }

    // ============================================
    // CHARGEMENT DE FICHIERS
    // ============================================

    public function require(string $type, string $name, bool $cache = true): mixed
    {
        $path = $this->getPath($type, $name);
        $cacheKey = $type . ':' . $name;

        if ($cache && $this->cacheEnabled && isset($this->cache[$cacheKey])) {
            return $this->cache[$cacheKey];
        }

        if (!is_readable($path)) {
            throw new RuntimeException("Fichier non lisible : {$name}");
        }

        try {
            $result = require $path;

            if ($cache && $this->cacheEnabled) {
                $this->cache[$cacheKey] = $result;
            }

            return $result;
        } catch (Throwable $e) {
            $this->logger?->error("Erreur lors du chargement du fichier", [
                'name' => $name,
                'error' => $e->getMessage(),
            ]);
            throw new RuntimeException("Erreur lors du chargement du fichier : {$name}", 0, $e);
        }
    }

    public function requireArray(string $type, string $name, bool $cache = true): array
    {
        $result = $this->require($type, $name, $cache);
        $path = $this->getPath($type, $name);
        if (defined('ROOT_DIR'))
            $path = \Core\Support\Str::replaceFirst(ROOT_DIR, '/', $path);
        if (!is_array($result)) {
            throw new RuntimeException("Le fichier {$path} doit retourner un tableau");
        }

        return $result;
    }

    public function include(string $type, string $name, array $data = []): void
    {
        $path = $this->getPath($type, $name);

        if (!is_readable($path)) {
            throw new RuntimeException("Fichier non lisible : {$name}");
        }

        extract($data, EXTR_SKIP);
        include $path;
    }

    public function clearCache(?string $type = null, ?string $name = null): void
    {
        if ($type === null && $name === null) {
            $this->cache = [];
            return;
        }

        if ($type !== null && $name !== null) {
            unset($this->cache[$type . ':' . $name]);
            return;
        }

        if ($type !== null) {
            $prefix = $type . ':';
            foreach (array_keys($this->cache) as $key) {
                if (str_starts_with($key, $prefix)) {
                    unset($this->cache[$key]);
                }
            }
        }
    }

    // ============================================
    // UTILITAIRES
    // ============================================

    public function getSize(string $type, string $name): int
    {
        $path = $this->getPath($type, $name);

        if (!file_exists($path)) {
            throw new RuntimeException("Fichier introuvable : {$name}");
        }

        $size = filesize($path);
        if ($size === false) {
            throw new RuntimeException("Impossible d'obtenir la taille du fichier : {$name}");
        }

        return $size;
    }

    public function getFormattedSize(string $type, string $name, int $precision = 2): string
    {
        $bytes = $this->getSize($type, $name);
        $units = ['B', 'KB', 'MB', 'GB', 'TB', 'PB'];

        $i = 0;
        while ($bytes >= 1024 && $i < count($units) - 1) {
            $bytes /= 1024;
            $i++;
        }

        return round($bytes, $precision) . ' ' . $units[$i];
    }

    public function getMimeType(string $type, string $name): string
    {
        $path = $this->getPath($type, $name);

        if (!file_exists($path)) {
            throw new RuntimeException("Fichier introuvable : {$name}");
        }

        return mime_content_type($path) ?: 'application/octet-stream';
    }

    public function getExtension(string $type, string $name): string
    {
        return pathinfo($this->getPath($type, $name), PATHINFO_EXTENSION);
    }

    public function getBaseName(string $type, string $name): string
    {
        return basename($this->getPath($type, $name));
    }

    public function getFileName(string $type, string $name): string
    {
        return pathinfo($this->getPath($type, $name), PATHINFO_FILENAME);
    }

    public function isReadable(string $type, string $name): bool
    {
        try {
            $path = $this->getPath($type, $name);
            return file_exists($path) && is_readable($path);
        } catch (Throwable) {
            return false;
        }
    }

    public function isWritable(string $type, string $name): bool
    {
        try {
            $path = $this->getPath($type, $name);
            return file_exists($path) && is_writable($path);
        } catch (Throwable) {
            return false;
        }
    }

    // ============================================
    // INTERFACE FLUENTE
    // ============================================

    public static function create(string $basePath, array $paths = [], ?LoggerInterface $logger = null): self
    {
        return new self($basePath, $paths, $logger);
    }

    public function setDefaultChunkSize(int $size): self
    {
        $this->defaultChunkSize = $size;
        return $this;
    }

    public function setCacheEnabled(bool $enabled): self
    {
        $this->cacheEnabled = $enabled;
        if (!$enabled) {
            $this->clearCache();
        }
        return $this;
    }

    public function getBasePath(): string
    {
        return $this->basePath;
    }
}
