<?php

namespace Core\Filesystem;

use Core\Logging\LoggerInterface;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * FileWriter — Écriture robuste et sécurisée de fichiers.
 *
 * Toute écriture passe par un fichier temporaire + rename() (écriture atomique)
 * et invalide le cache de FileInterface après coup.
 */
class FileWriter implements FileWriterInterface
{
    private const FILE_PERMISSIONS = 0644;
    private const DEFAULT_ROTATION_SIZE = 10 * 1024 * 1024;

    public function __construct(
        private readonly FileInterface $files,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    // -------------------------------------------------------------------------
    // Écriture de base
    // -------------------------------------------------------------------------

    public function write(string $type, string $name, string $content): bool
    {
        $path = $this->resolvePath($type, $name);
        $this->files->ensureDirectory(dirname($path));

        return $this->writeAtomic($path, $content, $type, $name);
    }

    public function append(string $type, string $name, string $content): bool
    {
        $path = $this->resolvePath($type, $name);
        $this->files->ensureDirectory(dirname($path));

        $result = file_put_contents($path, $content, FILE_APPEND | LOCK_EX);

        if ($result === false) {
            $this->logger?->error("FileWriter: échec append", ['path' => $path]);
            throw new RuntimeException("Impossible d'écrire dans le fichier : {$name}");
        }

        $this->files->clearCache($type, $name);
        return true;
    }

    public function appendLine(string $type, string $name, string $line, bool $unique = false): bool
    {
        if ($unique && $this->containsLine($type, $name, $line)) {
            $this->logger?->info("FileWriter: ligne déjà présente, ignorée", ['name' => $name]);
            return false;
        }

        return $this->append($type, $name, $line . PHP_EOL);
    }

    public function prepend(string $type, string $name, string $content): bool
    {
        $path = $this->resolvePath($type, $name);
        $existing = file_exists($path) ? (file_get_contents($path) ?: '') : '';

        return $this->writeAtomic($path, $content . $existing, $type, $name);
    }

    public function insertLine(string $type, string $name, string $line, string|int $position = 'last'): bool
    {
        $path = $this->resolvePath($type, $name);

        $lines = file_exists($path) ? (file($path, FILE_IGNORE_NEW_LINES) ?: []) : [];

        switch ($position) {
            case 'first':
                array_unshift($lines, $line);
                break;

            case 'last':
                $lines[] = $line;
                break;

            default:
                if (!is_int($position) || $position < 0 || $position > count($lines)) {
                    throw new InvalidArgumentException("Position invalide : {$position}");
                }
                array_splice($lines, $position, 0, [$line]);
        }

        return $this->writeAtomic($path, implode(PHP_EOL, $lines) . PHP_EOL, $type, $name);
    }

    // -------------------------------------------------------------------------
    // Remplacement et suppression
    // -------------------------------------------------------------------------

    public function replace(string $type, string $name, string $search, string $replacement): bool
    {
        $path = $this->resolvePath($type, $name);
        $this->assertWritable($path, $name);

        $content = file_get_contents($path);
        if ($content === false) {
            throw new RuntimeException("Impossible de lire le fichier pour remplacement : {$name}");
        }

        return $this->writeAtomic($path, str_replace($search, $replacement, $content), $type, $name);
    }

    public function replaceRegex(string $type, string $name, string $pattern, string $replacement): bool
    {
        $path = $this->resolvePath($type, $name);
        $this->assertWritable($path, $name);

        $content = file_get_contents($path);
        if ($content === false) {
            throw new RuntimeException("Impossible de lire le fichier pour remplacement : {$name}");
        }

        $newContent = preg_replace($pattern, $replacement, $content);
        if ($newContent === null) {
            $this->logger?->error("FileWriter: regex invalide", ['pattern' => $pattern]);
            throw new InvalidArgumentException("Expression régulière invalide : {$pattern}");
        }

        return $this->writeAtomic($path, $newContent, $type, $name);
    }

    public function removeLines(string $type, string $name, callable $predicate): int
    {
        $path = $this->resolvePath($type, $name);
        $this->assertWritable($path, $name);

        $lines = file($path, FILE_IGNORE_NEW_LINES) ?: [];
        $before = count($lines);
        $kept = array_values(array_filter($lines, fn($l) => !$predicate($l)));

        $this->writeAtomic($path, implode(PHP_EOL, $kept) . PHP_EOL, $type, $name);

        $removed = $before - count($kept);
        $this->logger?->info("FileWriter: lignes supprimées", ['count' => $removed, 'name' => $name]);
        return $removed;
    }

    public function truncate(string $type, string $name): bool
    {
        $path = $this->resolvePath($type, $name);

        $handle = fopen($path, 'w');
        if ($handle === false) {
            $this->logger?->error("FileWriter: impossible de tronquer", ['path' => $path]);
            throw new RuntimeException("Impossible de tronquer le fichier : {$name}");
        }

        fclose($handle);
        $this->files->clearCache($type, $name);

        $this->logger?->info("FileWriter: fichier tronqué", ['name' => $name]);
        return true;
    }

    // -------------------------------------------------------------------------
    // Rotation de logs
    // -------------------------------------------------------------------------

    public function rotateLog(
        string $logName,
        int $maxSize = self::DEFAULT_ROTATION_SIZE,
        int $keepVersions = 5
    ): bool {
        if (!$this->files->exists('log', $logName)) {
            return false;
        }

        if ($this->files->getSize('log', $logName) < $maxSize) {
            return false;
        }

        $timestamp = date('Y-m-d_His');
        $extension = pathinfo($logName, PATHINFO_EXTENSION);
        $baseName = pathinfo($logName, PATHINFO_FILENAME);
        $rotatedName = "{$baseName}.{$timestamp}.{$extension}";

        $this->files->move('log', $logName, 'archive', $rotatedName);
        $this->logger?->info("FileWriter: rotation de log", ['from' => $logName, 'to' => $rotatedName]);

        if ($keepVersions > 0) {
            $this->pruneLogArchives($baseName, $extension, $keepVersions);
        }

        return true;
    }

    public function writeLog(
        string $logName,
        string $message,
        string $level = 'INFO',
        ?array $context = null
    ): bool {
        $timestamp = date('Y-m-d H:i:s');
        $level = strtoupper($level);
        $entry = "[{$timestamp}] [{$level}] {$message}";

        if ($context !== null) {
            $entry .= ' ' . json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        return $this->appendLine('log', $logName, $entry);
    }

    // -------------------------------------------------------------------------
    // Interne
    // -------------------------------------------------------------------------

    private function resolvePath(string $type, string $name): string
    {
        return $this->files->getPath($type, $name);
    }

    private function assertWritable(string $path, string $name): void
    {
        if (!file_exists($path)) {
            $this->logger?->error("FileWriter: fichier introuvable", ['path' => $path]);
            throw new RuntimeException("Fichier introuvable : {$name}");
        }

        if (!is_writable($path)) {
            $this->logger?->error("FileWriter: fichier non accessible en écriture", ['path' => $path]);
            throw new RuntimeException("Fichier non accessible en écriture : {$name}");
        }
    }

    private function writeAtomic(string $path, string $content, string $type, string $name): bool
    {
        $dir = dirname($path);
        $this->files->ensureDirectory($dir);

        $tmpPath = tempnam($dir, '.tmp_write_');
        if ($tmpPath === false) {
            $this->logger?->error("FileWriter: impossible de créer un fichier temporaire", ['dir' => $dir]);
            throw new RuntimeException("Impossible de créer un fichier temporaire pour : {$name}");
        }

        try {
            $result = file_put_contents($tmpPath, $content, LOCK_EX);

            if ($result === false) {
                $this->logger?->error("FileWriter: échec d'écriture atomique", ['path' => $path]);
                throw new RuntimeException("Impossible d'écrire dans le fichier : {$name}");
            }

            chmod($tmpPath, self::FILE_PERMISSIONS);

            if (!rename($tmpPath, $path)) {
                $this->logger?->error("FileWriter: échec du rename atomique", ['tmp' => $tmpPath, 'path' => $path]);
                throw new RuntimeException("Impossible de finaliser l'écriture du fichier : {$name}");
            }

            $this->files->clearCache($type, $name);
            return true;
        } catch (Throwable $e) {
            if (file_exists($tmpPath)) {
                @unlink($tmpPath);
            }
            throw $e;
        }
    }

    private function containsLine(string $type, string $name, string $line): bool
    {
        if (!$this->files->exists($type, $name)) {
            return false;
        }

        $path = $this->resolvePath($type, $name);
        $handle = fopen($path, 'rb');

        if ($handle === false) {
            return false;
        }

        try {
            while (!feof($handle)) {
                $current = fgets($handle);
                if ($current === false) {
                    break;
                }
                if (rtrim($current, "\r\n") === $line) {
                    return true;
                }
            }
        } finally {
            fclose($handle);
        }

        return false;
    }

    private function pruneLogArchives(string $base, string $ext, int $keep): void
    {
        $archives = $this->files->listFiles('archive', "{$base}.*.{$ext}");
        sort($archives);

        $toDelete = array_slice($archives, 0, max(0, count($archives) - $keep));

        foreach ($toDelete as $archive) {
            $this->files->delete('archive', $archive);
            $this->logger?->info("FileWriter: archive supprimée", ['archive' => $archive]);
        }
    }
}