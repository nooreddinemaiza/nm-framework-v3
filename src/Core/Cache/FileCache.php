<?php

declare(strict_types=1);

namespace Core\Cache;

use Closure;
use Core\Filesystem\FileInterface;
use RuntimeException;

/**
 * Cache fichier.
 *
 * Format d'une entrée : "<expiresAt|0>\n<valeur sérialisée>".
 * L'échéance est en première ligne pour que le nettoyage n'ait pas à désérialiser
 * les valeurs (0 = pas d'expiration).
 *
 * Garanties :
 *  - écriture atomique (fichier temporaire + rename) : un lecteur ne voit jamais
 *    un fichier à moitié écrit ;
 *  - update()/increment() sérialisés par verrou (flock) : pas de mises à jour perdues ;
 *  - nettoyage automatique des fichiers expirés (loterie + intervalle minimal),
 *    et purgeExpired() appelable depuis un cron.
 */
final class FileCache implements CacheInterface
{
    /** Nombre fixe de fichiers de verrou : borné, ils ne s'accumulent jamais. */
    private const LOCK_STRIPES = 64;

    /** Âge (secondes) au-delà duquel un fichier .tmp orphelin est supprimé. */
    private const TMP_MAX_AGE = 3600;

    private bool $prepared = false;

    /**
     * @param int $gcLottery 1 chance sur N de tenter un nettoyage à chaque écriture (0 = désactivé).
     * @param int $gcMinInterval Délai minimal (secondes) entre deux nettoyages automatiques.
     */
    public function __construct(
        private readonly FileInterface $filesystem,
        private readonly string $directory = 'cache',
        private readonly string $cacheType = 'cache',
        private readonly bool $enabled = false,
        private readonly int $gcLottery = 100,
        private readonly int $gcMinInterval = 300,
    ) {
        $this->ensureCacheTypeExists();
    }

    public function enabled(): bool
    {
        return $this->enabled;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $entry = $this->read($key);

        return $entry !== null ? $entry['value'] : $default;
    }

    public function set(string $key, mixed $value, ?int $ttlSeconds = null): bool
    {
        if ($ttlSeconds !== null && $ttlSeconds <= 0) {
            return $this->delete($key);
        }

        $expiresAt = $ttlSeconds !== null ? time() + $ttlSeconds : null;
        $filename = $this->getFilename($key);

        $ok = $this->withLock($filename, fn (): bool => $this->writeEntry($filename, $value, $expiresAt));

        $this->maybePurge();

        return $ok;
    }

    public function has(string $key): bool
    {
        return $this->read($key) !== null;
    }

    public function delete(string $key): bool
    {
        $filename = $this->getFilename($key);

        return $this->withLock($filename, fn (): bool => $this->deleteFile($filename));
    }

    public function clear(): bool
    {
        $this->ensureCacheTypeExists();
        $ok = true;

        foreach (['*.cache', '*.tmp'] as $pattern) {
            foreach ($this->filesystem->listFiles($this->cacheType, $pattern) as $file) {
                $ok = $this->deleteFile($file) && $ok;
            }
        }

        return $ok;
    }

    public function remember(string $key, ?int $ttlSeconds, Closure $callback): mixed
    {
        // Une seule lecture : has() puis get() pouvait voir l'entrée expirer entre les deux.
        $entry = $this->read($key);
        if ($entry !== null) {
            return $entry['value'];
        }

        $value = $callback();
        $this->set($key, $value, $ttlSeconds);

        return $value;
    }

    public function increment(string $key, int $by = 1): int
    {
        return (int) $this->update(
            $key,
            static fn (mixed $current): int => (int) $current + $by,
            null,
            true,
        );
    }

    public function decrement(string $key, int $by = 1): int
    {
        return $this->increment($key, -$by);
    }

    public function update(string $key, Closure $callback, ?int $ttlSeconds = null, bool $keepTtl = false): mixed
    {
        $filename = $this->getFilename($key);

        $result = $this->withLock($filename, function () use ($key, $filename, $callback, $ttlSeconds, $keepTtl): mixed {
            // cleanup=false : on est déjà sous verrou, pas de verrou imbriqué.
            $entry = $this->read($key, false);

            $new = $callback($entry['value'] ?? null, $entry !== null);

            if ($keepTtl && $entry !== null) {
                $expiresAt = $entry['expiresAt'];
            } else {
                $expiresAt = $ttlSeconds !== null ? time() + $ttlSeconds : null;
            }

            if (!$this->writeEntry($filename, $new, $expiresAt)) {
                throw new RuntimeException("Impossible d'écrire l'entrée de cache [{$key}].");
            }

            return $new;
        });

        $this->maybePurge();

        return $result;
    }

    /**
     * Supprime tous les fichiers de cache expirés (ou illisibles / ancien format).
     * Appelée automatiquement de façon probabiliste, et utilisable depuis un cron.
     */
    public function purgeExpired(): int
    {
        $this->ensureCacheTypeExists();

        $purged = 0;
        $now = time();

        foreach ($this->filesystem->listFiles($this->cacheType, '*.cache') as $file) {
            // Pré-test sans verrou (lecture d'une seule ligne), puis re-test sous verrou.
            if (!$this->isStale($file, $now)) {
                continue;
            }

            $purged += $this->withLock($file, function () use ($file, $now): int {
                if (!$this->isStale($file, $now)) {
                    return 0; // réécrit entre-temps par une autre requête
                }

                return $this->deleteFile($file) ? 1 : 0;
            });
        }

        // Fichiers temporaires orphelins (processus tué pendant une écriture).
        foreach ($this->filesystem->listFiles($this->cacheType, '*.tmp') as $tmp) {
            $path = $this->path($tmp);
            $mtime = @filemtime($path);
            if ($mtime !== false && $now - $mtime > self::TMP_MAX_AGE) {
                @unlink($path);
            }
        }

        return $purged;
    }

    // ------------------------------------------------------------------
    // Internes
    // ------------------------------------------------------------------

    /**
     * @return array{value: mixed, expiresAt: int|null}|null
     */
    private function read(string $key, bool $cleanup = true): ?array
    {
        $filename = $this->getFilename($key);

        if (!$this->filesystem->exists($this->cacheType, $filename)) {
            return null;
        }

        try {
            $raw = $this->filesystem->read($this->cacheType, $filename);
        } catch (RuntimeException) {
            return null;
        }

        $entry = $this->decode($raw);

        if ($entry !== null && ($entry['expiresAt'] === null || $entry['expiresAt'] > time())) {
            return $entry;
        }

        // Expirée ou corrompue : on supprime physiquement (sous verrou, avec re-vérification).
        if ($cleanup) {
            $this->discardIfInvalid($filename);
        }

        return null;
    }

    /**
     * @return array{value: mixed, expiresAt: int|null}|null
     */
    private function decode(string $raw): ?array
    {
        $pos = strpos($raw, "\n");
        if ($pos === false) {
            return null;
        }

        $head = substr($raw, 0, $pos);
        if ($head === '' || !ctype_digit($head)) {
            return null; // corrompu ou ancien format (sera purgé)
        }

        $payload = substr($raw, $pos + 1);

        // Le contenu vient uniquement de set()/update() (jamais d'une entrée utilisateur directe).
        $value = @unserialize($payload);
        if ($value === false && $payload !== 'b:0;') {
            return null;
        }

        $expiresAt = (int) $head;

        return ['value' => $value, 'expiresAt' => $expiresAt === 0 ? null : $expiresAt];
    }

    private function writeEntry(string $filename, mixed $value, ?int $expiresAt): bool
    {
        $this->ensureCacheTypeExists();

        $payload = ($expiresAt ?? 0) . "\n" . serialize($value);
        $target = $this->path($filename);
        $tmp = $this->path(bin2hex(random_bytes(8)) . '.tmp');

        if (@file_put_contents($tmp, $payload) === false) {
            // Le dossier a pu être supprimé en dehors de l'application : on le recrée une fois.
            $this->prepared = false;
            $this->ensureCacheTypeExists();

            if (@file_put_contents($tmp, $payload) === false) {
                return false;
            }
        }

        if (!@rename($tmp, $target)) {
            @unlink($tmp);

            return false;
        }

        return true;
    }

    private function deleteFile(string $filename): bool
    {
        if (!$this->filesystem->exists($this->cacheType, $filename)) {
            return true;
        }

        return $this->filesystem->delete($this->cacheType, $filename);
    }

    private function discardIfInvalid(string $filename): void
    {
        $this->withLock($filename, function () use ($filename): void {
            $raw = @file_get_contents($this->path($filename));
            if ($raw === false) {
                return;
            }

            $entry = $this->decode($raw);
            if ($entry === null || ($entry['expiresAt'] !== null && $entry['expiresAt'] <= time())) {
                $this->deleteFile($filename);
            }
        });
    }

    /**
     * Lit uniquement la première ligne : pas de désérialisation des valeurs.
     */
    private function isStale(string $filename, int $now): bool
    {
        $handle = @fopen($this->path($filename), 'rb');
        if ($handle === false) {
            return false; // disparu entre-temps
        }

        $head = fgets($handle, 32);
        fclose($handle);

        if ($head === false) {
            return true; // fichier vide
        }

        $head = rtrim($head, "\n");
        if ($head === '' || !ctype_digit($head)) {
            return true; // corrompu ou ancien format
        }

        $expiresAt = (int) $head;

        return $expiresAt !== 0 && $expiresAt <= $now;
    }

    /**
     * Verrou exclusif par « stripe » dérivé du nom de fichier : le nombre de fichiers
     * de verrou est borné (LOCK_STRIPES), contrairement à un verrou par clé.
     *
     * @template T
     * @param Closure(): T $callback
     * @return T
     */
    private function withLock(string $filename, Closure $callback): mixed
    {
        $this->ensureCacheTypeExists();

        $lockFile = $this->path(sprintf('lock-%02d.lck', crc32($filename) % self::LOCK_STRIPES));
        $handle = @fopen($lockFile, 'cb');

        if ($handle === false) {
            throw new RuntimeException("Impossible d'ouvrir le fichier de verrou [{$lockFile}].");
        }

        try {
            if (!flock($handle, LOCK_EX)) {
                throw new RuntimeException("Impossible d'obtenir le verrou [{$lockFile}].");
            }

            return $callback();
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /**
     * Nettoyage opportuniste : loterie + délai minimal entre deux passes
     * (fichier .gc dont la date de modification sert de repère).
     */
    private function maybePurge(): void
    {
        if ($this->gcLottery <= 0 || random_int(1, $this->gcLottery) !== 1) {
            return;
        }

        $stamp = $this->path('.gc');
        $last = @filemtime($stamp);

        if ($last !== false && time() - $last < $this->gcMinInterval) {
            return;
        }

        // On « réserve » la passe avant de l'exécuter pour éviter les passes concurrentes.
        @touch($stamp);

        $this->purgeExpired();
    }

    private function path(string $name): string
    {
        return $this->filesystem->getPath($this->cacheType, $name);
    }

    private function getFilename(string $key): string
    {
        return hash('sha256', $key) . '.cache';
    }

    private function ensureCacheTypeExists(): void
    {
        if ($this->prepared) {
            return;
        }

        if (!$this->filesystem->hasPath($this->cacheType)) {
            $this->filesystem->reserveType($this->cacheType);
            $this->filesystem->setPath($this->cacheType, $this->directory);
        }

        $this->filesystem->ensureDirectory($this->filesystem->getPath($this->cacheType));

        $this->prepared = true;
    }
}