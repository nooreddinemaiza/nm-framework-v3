<?php

namespace Core\Filesystem;

/**
 * Interface pour le gestionnaire de fichiers
 */
interface FileInterface
{
    // ============================================
    // CONFIGURATION
    // ============================================

    public function setPath(string $type, string $path): self;
    public function getPath(string $type, string $name = ''): string;
    public function getDirectoryPath(string $type): string;
    public function hasPath(string $type, bool $setNewPath = false): bool;
    public function getPaths(): array;
    public function reserveType(string $type): self;

    // ============================================
    // OPÉRATIONS SUR LES FICHIERS
    // ============================================

    public function exists(string $type, string $name): bool;
    public function read(string $type, string $name): string;
    public function readStream(string $type, string $name, callable $callback, ?int $chunkSize = null): bool;
    public function write(string $type, string $name, string $content, bool $append = false): bool;
    public function writeStream(string $type, string $name, $content, bool $append = false, ?int $chunkSize = null): bool;
    public function delete(string $type, string $name): bool;
    public function copy(string $sourceType, string $sourceName, string $destType, string $destName): bool;
    public function copyStream(string $sourceType, string $sourceName, string $destType, string $destName, ?int $chunkSize = null): bool;
    public function move(string $sourceType, string $sourceName, string $destType, string $destName): bool;
    public function rename(string $type, string $oldName, string $newName): bool;
    public function getInfo(string $type, string $name): array;

    // ============================================
    // OPÉRATIONS SUR LES RÉPERTOIRES
    // ============================================

    public function createDirectory(string $type, string $name = '', int $permissions = 0755): bool;
    public function deleteDirectory(string $type, string $name = '', bool $recursive = false): bool;
    public function listFiles(string $type, string $pattern = '*', bool $fullPath = false): array;
    public function listDirectories(string $type, bool $fullPath = false): array;
    public function isDirectoryEmpty(string $type, string $name = ''): bool;
    public function ensureDirectory(string $path, int $permissions = 0755): void;

    // ============================================
    // CHARGEMENT DE FICHIERS
    // ============================================

    public function require(string $type, string $name, bool $cache = true): mixed;
    public function requireArray(string $type, string $name, bool $cache = true): array;
    public function include(string $type, string $name, array $data = []): void;
    public function clearCache(?string $type = null, ?string $name = null): void;

    // ============================================
    // UTILITAIRES
    // ============================================

    public function getSize(string $type, string $name): int;
    public function getFormattedSize(string $type, string $name, int $precision = 2): string;
    public function getMimeType(string $type, string $name): string;
    public function getExtension(string $type, string $name): string;
    public function getBaseName(string $type, string $name): string;
    public function getFileName(string $type, string $name): string;
    public function isReadable(string $type, string $name): bool;
    public function isWritable(string $type, string $name): bool;
}