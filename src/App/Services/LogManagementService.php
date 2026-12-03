<?php

declare(strict_types=1);

namespace App\Services;

use Core\Filesystem\Filesystem;
use Core\Filesystem\LineFilter;
use Core\Logging\LoggerInterface;
use Core\Logging\LogLevel;
use InvalidArgumentException;
use RuntimeException;

/**
 * Gestion des fichiers de logs depuis le dashboard (super-admin uniquement,
 * contrôle fait dans le contrôleur).
 *
 * Deux types de chemins Filesystem sont utilisés : "log" (fichiers actifs)
 * et "archive" (fichiers issus de la rotation).
 *
 * Deux formats de ligne sont reconnus :
 *   FileLogger::format()      → "[2026-11-06 19:00:00] error: message {json}"
 *   FileWriter::writeLog()    → "[2026-11-06 19:00:00] [ERROR] message {json}"
 */
final class LogManagementService
{
    public const TYPES = ['log', 'archive'];

    private const MAX_PER_PAGE      = 200;
    private const MAX_LINE_LENGTH   = 5000;
    private const MAX_STATS_BYTES   = 20 * 1024 * 1024;

    private const LINE_PATTERN = '/^\[(?<ts>\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2})\]\s+(?:\[(?<l1>[A-Za-z]+)\]|(?<l2>[A-Za-z]+):)\s?(?<msg>.*)$/s';

    public function __construct(
        private readonly Filesystem $fs,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    // -------------------------------------------------------------------------
    // Fichiers
    // -------------------------------------------------------------------------

    /**
     * @return list<array{type:string,name:string,key:string,size:int,size_formatted:string,modified:string}>
     */
    public function files(): array
    {
        $files  = $this->fs->files();
        $result = [];

        foreach (self::TYPES as $type) {
            if (!$files->hasPath($type)) {
                continue;
            }

            foreach ($files->listFiles($type) as $name) {
                if (str_starts_with($name, '.')) { // fichiers temporaires d'écriture atomique
                    continue;
                }

                $path = $files->getPath($type, $name);
                $modified = filemtime($path);
                if ($modified === false) {
                    throw new RuntimeException("Impossible de lire la date de modification du log : {$name}");
                }

                $result[] = [
                    'type'           => $type,
                    'name'           => $name,
                    'key'            => "{$type}:{$name}",
                    'size'           => $files->getSize($type, $name),
                    'size_formatted' => $files->getFormattedSize($type, $name),
                    'modified'       => date('Y-m-d H:i:s', $modified),
                ];
            }
        }

        usort($result, static fn(array $a, array $b): int =>
            [$a['type'] === 'log' ? 0 : 1, $b['modified']] <=> [$b['type'] === 'log' ? 0 : 1, $a['modified']]
        );

        return $result;
    }

    // -------------------------------------------------------------------------
    // Lecture
    // -------------------------------------------------------------------------

    /**
     * Entrées filtrées, de la plus récente à la plus ancienne.
     *
     * @param array{level?:string,q?:string,date_from?:string,date_to?:string} $filters
     * @return array{data:list<array<string,mixed>>,meta:array<string,int>}
     */
    public function entries(string $type, string $name, array $filters = [], int $page = 1, int $perPage = 50): array
    {
        $this->assertKnownFile($type, $name);

        $perPage = max(1, min(self::MAX_PER_PAGE, $perPage));
        $reader  = $this->fs->reader();
        $filter  = $this->buildFilter($filters);

        $total    = $reader->countFiltered($type, $name, $filter);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page     = max(1, min($page, $lastPage));

        // Page 1 = les dernières lignes du fichier.
        $end   = $total - ($page - 1) * $perPage;
        $start = max(0, $end - $perPage);

        $items = [];
        $index = 0;
        foreach ($reader->readFiltered($type, $name, $filter) as $lineNumber => $line) {
            if ($index >= $end) {
                break;
            }
            if ($index >= $start) {
                $items[] = $this->parseLine($lineNumber + 1, $line);
            }
            $index++;
        }

        return [
            'data' => array_reverse($items),
            'meta' => [
                'current_page' => $page,
                'last_page'    => $lastPage,
                'total'        => $total,
                'per_page'     => $perPage,
            ],
        ];
    }

    /**
     * Compte des lignes par niveau (un seul passage). Null si le fichier est trop gros.
     *
     * @return array{total:int,levels:array<string,int>}|null
     */
    public function stats(string $type, string $name): ?array
    {
        $this->assertKnownFile($type, $name);

        if ($this->fs->files()->getSize($type, $name) > self::MAX_STATS_BYTES) {
            return null;
        }

        $levels = array_fill_keys(array_map(static fn(LogLevel $l): string => $l->value, LogLevel::cases()), 0);
        $total  = 0;

        foreach ($this->fs->reader()->readLines($type, $name, true) as $line) {
            $total++;
            if (preg_match(self::LINE_PATTERN, $line, $m) === 1) {
                $level = strtolower($m['l1'] !== '' ? $m['l1'] : ($m['l2'] ?? ''));
                if (isset($levels[$level])) {
                    $levels[$level]++;
                }
            }
        }

        return ['total' => $total, 'levels' => $levels];
    }

    // -------------------------------------------------------------------------
    // Actions
    // -------------------------------------------------------------------------

    /** Archive un fichier actif (rotation forcée, quelle que soit sa taille). */
    public function rotate(string $name, array $actor = []): bool
    {
        $this->assertKnownFile('log', $name);

        $rotated = $this->fs->writer()->rotateLog($name, 0, 5);
        if ($rotated) {
            $this->logger?->warning('Rotation manuelle du log {file}', ['file' => $name] + $actor);
        }

        return $rotated;
    }

    /** Vide un fichier actif. */
    public function clear(string $name, array $actor = []): void
    {
        $this->assertKnownFile('log', $name);

        $this->fs->writer()->truncate('log', $name);
        $this->logger?->warning('Log {file} vidé manuellement', ['file' => $name] + $actor);
    }

    /** Supprime une archive (les fichiers actifs ne sont jamais supprimés). */
    public function deleteArchive(string $name, array $actor = []): bool
    {
        $this->assertKnownFile('archive', $name);

        $deleted = $this->fs->files()->delete('archive', $name);
        if ($deleted) {
            $this->logger?->warning('Archive de log {file} supprimée', ['file' => $name] + $actor);
        }

        return $deleted;
    }

    // -------------------------------------------------------------------------
    // Interne
    // -------------------------------------------------------------------------

    /**
     * Seuls les fichiers réellement présents dans les dossiers "log" / "archive"
     * sont accessibles : pas de chemin libre fourni par le client.
     */
    private function assertKnownFile(string $type, string $name): void
    {
        if (!in_array($type, self::TYPES, true)
            || $name === ''
            || $name !== basename($name)
            || str_starts_with($name, '.')
            || !$this->fs->files()->exists($type, $name)
        ) {
            throw new InvalidArgumentException('Fichier de log introuvable.');
        }
    }

    /** @param array{level?:string,q?:string,date_from?:string,date_to?:string} $filters */
    private function buildFilter(array $filters): LineFilter
    {
        $filter = LineFilter::new()->notEmpty();

        $level = LogLevel::tryFrom(strtolower(trim((string) ($filters['level'] ?? ''))));
        if ($level !== null) {
            $v = $level->value;
            $filter = $filter->matches("/^\\[[^\\]]+\\]\\s+(?:\\[{$v}\\]|{$v}:)/i");
        }

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $filter = $filter->contains($q, false);
        }

        $from = $this->validDate($filters['date_from'] ?? '');
        $to   = $this->validDate($filters['date_to'] ?? '');
        if ($from !== null || $to !== null) {
            $filter = $filter->where(static function (string $line) use ($from, $to): bool {
                if (preg_match('/^\[(\d{4}-\d{2}-\d{2})/', $line, $m) !== 1) {
                    return false;
                }
                return ($from === null || $m[1] >= $from) && ($to === null || $m[1] <= $to);
            });
        }

        return $filter->compile();
    }

    private function validDate(mixed $value): ?string
    {
        $value = trim((string) $value);

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? $value : null;
    }

    /** @return array<string,mixed> */
    private function parseLine(int $number, string $line): array
    {
        if (function_exists('mb_strlen')) {
            $truncated = mb_strlen($line) > self::MAX_LINE_LENGTH;
            $raw = $truncated ? mb_substr($line, 0, self::MAX_LINE_LENGTH) : $line;
        } elseif (preg_match('//u', $line) === 1) {
            $truncated = preg_match('/^.{'.(self::MAX_LINE_LENGTH + 1).'}/us', $line) === 1;
            $raw = $truncated
                ? (preg_match('/^.{0,'.self::MAX_LINE_LENGTH.'}/us', $line, $match) === 1 ? $match[0] : '')
                : $line;
        } else {
            $truncated = strlen($line) > self::MAX_LINE_LENGTH;
            $raw = $truncated ? substr($line, 0, self::MAX_LINE_LENGTH) : $line;
        }

        if (preg_match(self::LINE_PATTERN, $raw, $m) === 1) {
            $level = strtolower($m['l1'] !== '' ? $m['l1'] : ($m['l2'] ?? ''));

            return [
                'line'      => $number,
                'timestamp' => str_replace('T', ' ', $m['ts']),
                'level'     => LogLevel::tryFrom($level)?->value ?? $level,
                'message'   => $m['msg'],
                'truncated' => $truncated,
            ];
        }

        // Ligne de continuation (stack trace, message multi-lignes…)
        return [
            'line'      => $number,
            'timestamp' => null,
            'level'     => null,
            'message'   => $raw,
            'truncated' => $truncated,
        ];
    }
}