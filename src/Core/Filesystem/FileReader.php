<?php

namespace Core\Filesystem;

use Core\Logging\LoggerInterface;
use DateTimeInterface;
use Generator;
use InvalidArgumentException;
use RuntimeException;

/**
 * FileReader — Lecture robuste et performante de fichiers.
 *
 * S'appuie sur une instance FileInterface pour la résolution des chemins
 * (plus de couplage statique) et accepte un logger optionnel injecté.
 */
class FileReader implements FileReaderInterface
{
    private const DEFAULT_CHUNK_SIZE = 65536;

    public function __construct(
        private readonly FileInterface $files,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    // -------------------------------------------------------------------------
    // Lecture simple
    // -------------------------------------------------------------------------

    public function read(string $type, string $name): string
    {
        $path = $this->resolvePath($type, $name);
        $this->assertReadable($path, $name);

        $content = file_get_contents($path);

        if ($content === false) {
            $this->logger?->error("FileReader: échec de lecture", ['path' => $path]);
            throw new RuntimeException("Impossible de lire le fichier : {$name}");
        }

        return $content;
    }

    public function readAllLines(string $type, string $name, bool $skipEmpty = false): array
    {
        $path = $this->resolvePath($type, $name);
        $this->assertReadable($path, $name);

        $flags = FILE_IGNORE_NEW_LINES | ($skipEmpty ? FILE_SKIP_EMPTY_LINES : 0);
        $lines = file($path, $flags);

        if ($lines === false) {
            $this->logger?->error("FileReader: échec de lecture par lignes", ['path' => $path]);
            throw new RuntimeException("Impossible de lire les lignes du fichier : {$name}");
        }

        return $lines;
    }

    public function head(string $type, string $name, int $limit = 50): array
    {
        if ($limit <= 0) {
            throw new InvalidArgumentException("Le nombre de lignes doit être supérieur à 0");
        }

        $lines = [];
        foreach ($this->readLines($type, $name) as $line) {
            $lines[] = $line;
            if (count($lines) >= $limit) {
                break;
            }
        }

        return $lines;
    }

    public function tail(string $type, string $name, int $limit = 50): array
    {
        if ($limit <= 0) {
            throw new InvalidArgumentException("Le nombre de lignes doit être supérieur à 0");
        }

        $path = $this->resolvePath($type, $name);
        $this->assertReadable($path, $name);

        $fileSize = filesize($path);
        if ($fileSize === false) {
            throw new RuntimeException("Impossible d'obtenir la taille du fichier : {$name}");
        }

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            $this->logger?->error("FileReader: impossible d'ouvrir", ['path' => $path]);
            throw new RuntimeException("Impossible d'ouvrir le fichier : {$name}");
        }

        try {
            return $this->readLastLines($handle, $fileSize, $limit);
        } finally {
            fclose($handle);
        }
    }

    public function slice(string $type, string $name, int $from, int $to): array
    {
        if ($from < 0 || $to < $from) {
            throw new InvalidArgumentException("Plage invalide : from={$from}, to={$to}");
        }

        $lines = [];
        $index = 0;

        foreach ($this->readLines($type, $name) as $line) {
            if ($index > $to) {
                break;
            }
            if ($index >= $from) {
                $lines[] = $line;
            }
            $index++;
        }

        return $lines;
    }

    // -------------------------------------------------------------------------
    // Streaming / Générateurs
    // -------------------------------------------------------------------------

    public function readLines(string $type, string $name, bool $skipEmpty = false): Generator
    {
        $path = $this->resolvePath($type, $name);
        $this->assertReadable($path, $name);

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            $this->logger?->error("FileReader: impossible d'ouvrir en streaming", ['path' => $path]);
            throw new RuntimeException("Impossible d'ouvrir le fichier : {$name}");
        }

        try {
            $lineNumber = 0;
            while (!feof($handle)) {
                $line = fgets($handle);
                if ($line === false) {
                    break;
                }
                $line = rtrim($line, "\r\n");
                if ($skipEmpty && $line === '') {
                    continue;
                }
                yield $lineNumber => $line;
                $lineNumber++;
            }
        } finally {
            fclose($handle);
        }
    }

    public function stream(string $type, string $name, int $chunkSize = self::DEFAULT_CHUNK_SIZE): Generator
    {
        if ($chunkSize <= 0) {
            throw new InvalidArgumentException("La taille du chunk doit être positive");
        }

        $path = $this->resolvePath($type, $name);
        $this->assertReadable($path, $name);

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            $this->logger?->error("FileReader: impossible de streamer", ['path' => $path]);
            throw new RuntimeException("Impossible d'ouvrir le fichier : {$name}");
        }

        try {
            $chunkIndex = 0;
            while (!feof($handle)) {
                $chunk = fread($handle, $chunkSize);
                if ($chunk === false) {
                    break;
                }
                yield $chunkIndex => $chunk;
                $chunkIndex++;
            }
        } finally {
            fclose($handle);
        }
    }

    // -------------------------------------------------------------------------
    // Recherche et filtrage
    // -------------------------------------------------------------------------

    public function search(
        string $type,
        string $name,
        string $pattern,
        bool $isRegex = false,
        int $contextLines = 0
    ): Generator {
        $path = $this->resolvePath($type, $name);
        $this->assertReadable($path, $name);

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException("Impossible d'ouvrir le fichier : {$name}");
        }

        try {
            $buffer = [];
            $bufferSize = max(0, $contextLines);
            $lineNumber = 0;

            while (!feof($handle)) {
                $line = fgets($handle);
                if ($line === false) {
                    break;
                }
                $line = rtrim($line, "\r\n");

                $matched = $isRegex
                    ? (bool) preg_match($pattern, $line)
                    : str_contains($line, $pattern);

                if ($matched) {
                    yield $lineNumber => [
                        'line' => $lineNumber,
                        'content' => $line,
                        'context_before' => $buffer,
                    ];
                }

                if ($bufferSize > 0) {
                    $buffer[] = $line;
                    if (count($buffer) > $bufferSize) {
                        array_shift($buffer);
                    }
                }

                $lineNumber++;
            }
        } finally {
            fclose($handle);
        }
    }

    public function filter(string $type, string $name, callable $predicate): Generator
    {
        foreach ($this->readLines($type, $name) as $lineNumber => $line) {
            if ($predicate($line)) {
                yield $lineNumber => $line;
            }
        }
    }

    public function readFiltered(string $type, string $name, LineFilter $filter): Generator
    {
        if ($filter->isEmpty()) {
            yield from $this->readLines($type, $name);
            return;
        }

        foreach ($this->readLines($type, $name) as $lineNumber => $line) {
            if ($filter->passes($line)) {
                yield $lineNumber => $line;
            }
        }
    }

    public function readFilteredArray(string $type, string $name, LineFilter $filter): array
    {
        $result = [];
        foreach ($this->readFiltered($type, $name, $filter) as $lineNumber => $line) {
            $result[$lineNumber] = $line;
        }
        return $result;
    }

    public function countFiltered(string $type, string $name, LineFilter $filter): int
    {
        $count = 0;
        foreach ($this->readFiltered($type, $name, $filter) as $_) {
            $count++;
        }
        return $count;
    }

    public function paginateFiltered(
        string $type,
        string $name,
        LineFilter $filter,
        int $page = 1,
        int $perPage = 50
    ): array {
        if ($page < 1) {
            throw new InvalidArgumentException("Le numéro de page doit être >= 1");
        }
        if ($perPage < 1) {
            throw new InvalidArgumentException("perPage doit être >= 1");
        }

        $offset = ($page - 1) * $perPage;
        $items = [];
        $total = 0;
        $seen = 0;

        foreach ($this->readFiltered($type, $name, $filter) as $lineNumber => $line) {
            $total++;

            if ($seen < $offset) {
                $seen++;
                continue;
            }

            if (count($items) < $perPage) {
                $items[$lineNumber] = $line;
                $seen++;
            }
        }

        return [
            'items' => $items,
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'pages' => (int) ceil($total / $perPage),
        ];
    }

    // -------------------------------------------------------------------------
    // Helpers logs
    // -------------------------------------------------------------------------

    public function readLogLevel(string $logName, string $level): Generator
    {
        $level = strtoupper(trim($level));
        return $this->filter('log', $logName, fn(string $line) => str_contains($line, "[{$level}]"));
    }

    public function readLogBetween(string $logName, DateTimeInterface $from, DateTimeInterface $to): Generator
    {
        $fromStr = $from->format('Y-m-d');
        $toStr = $to->format('Y-m-d');

        return $this->filter('log', $logName, function (string $line) use ($fromStr, $toStr): bool {
            if (!preg_match('/^(\d{4}-\d{2}-\d{2})/', $line, $m)) {
                return false;
            }
            return $m[1] >= $fromStr && $m[1] <= $toStr;
        });
    }

    public function countLines(string $type, string $name): int
    {
        $path = $this->resolvePath($type, $name);
        $this->assertReadable($path, $name);

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException("Impossible d'ouvrir le fichier : {$name}");
        }

        try {
            $count = 0;
            while (!feof($handle)) {
                $chunk = fread($handle, self::DEFAULT_CHUNK_SIZE);
                if ($chunk === false) {
                    break;
                }
                $count += substr_count($chunk, "\n");
            }
            return $count;
        } finally {
            fclose($handle);
        }
    }

    // -------------------------------------------------------------------------
    // Interne
    // -------------------------------------------------------------------------

    private function resolvePath(string $type, string $name): string
    {
        return $this->files->getPath($type, $name);
    }

    private function assertReadable(string $path, string $name): void
    {
        if (!file_exists($path)) {
            $this->logger?->error("FileReader: fichier introuvable", ['path' => $path]);
            throw new RuntimeException("Fichier introuvable : {$name}");
        }

        if (!is_readable($path)) {
            $this->logger?->error("FileReader: fichier non lisible", ['path' => $path]);
            throw new RuntimeException("Fichier non lisible : {$name}");
        }
    }

    private function readLastLines($handle, int $fileSize, int $limit): array
    {
        if ($fileSize === 0) {
            return [];
        }

        $lines = [];
        $pos = $fileSize;
        $chunkSize = min(self::DEFAULT_CHUNK_SIZE, $fileSize);
        $remainder = '';

        while ($pos > 0 && count($lines) <= $limit) {
            $pos = max(0, $pos - $chunkSize);
            $readSize = min($chunkSize, $fileSize - $pos);

            fseek($handle, $pos);
            $chunk = fread($handle, $readSize);

            if ($chunk === false) {
                break;
            }

            $chunk = $chunk . $remainder;
            $parts = explode("\n", $chunk);
            $remainder = array_shift($parts);

            foreach (array_reverse($parts) as $line) {
                array_unshift($lines, rtrim($line, "\r"));
                if (count($lines) >= $limit) {
                    break 2;
                }
            }
        }

        if ($remainder !== '' && count($lines) < $limit) {
            array_unshift($lines, rtrim($remainder, "\r"));
        }

        return array_slice($lines, -$limit);
    }
}