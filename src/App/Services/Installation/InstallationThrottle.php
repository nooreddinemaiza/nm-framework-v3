<?php

declare(strict_types=1);

namespace App\Services\Installation;

use Core\Exceptions\InvalidCredentianlsException;
use Core\Logging\LoggerInterface;

/**
 * Anti brute-force côté serveur, indépendant de la session (un attaquant
 * qui jette ses cookies ne contourne rien). Suivi par clé (ip, identité, cli).
 * 3 échecs / 10 min => blocage 1 min, puis ×2 à chaque récidive (plafond 1 h).
 * Jamais de blocage définitif.
 */
final class InstallationThrottle
{
    private const MAX_ATTEMPTS = 3;
    private const WINDOW = 600;
    private const BASE_LOCK = 60;
    private const MAX_LOCK = 3600;

    public function __construct(
        private readonly string $file,
        private readonly ?LoggerInterface $logger = null,
    ) {}

    /** @param list<string> $keys @throws InvalidCredentianlsException */
    public function assertAllowed(array $keys): void
    {
        $state = $this->mutate(static fn(array $s): array => $s);
        $now = time();
        foreach ($keys as $key) {
            $until = (int) ($state[$this->id($key)]['locked_until'] ?? 0);
            if ($until > $now) {
                $this->logger?->warning('Console authentication was throttled.');
                throw new InvalidCredentianlsException(errors: [
                    'error' => sprintf('Trop de tentatives. Réessayez dans %d minute(s).', (int) ceil(($until - $now) / 60)),
                ]);
            }
        }
    }

    /** @param list<string> $keys */
    public function recordFailure(array $keys): void
    {
        $this->mutate(function (array $s) use ($keys): array {
            $now = time();
            foreach ($keys as $key) {
                $id = $this->id($key);
                $e = $s[$id] ?? ['count' => 0, 'level' => 0, 'first_at' => $now, 'locked_until' => 0];
                if ($now - (int) $e['first_at'] > self::WINDOW) {
                    $e['count'] = 0;
                    $e['first_at'] = $now;
                }
                $e['count']++;
                $e['seen'] = $now;
                if ($e['count'] >= self::MAX_ATTEMPTS) {
                    $e['locked_until'] = $now + min(self::MAX_LOCK, self::BASE_LOCK * (2 ** (int) $e['level']));
                    $e['level']++;
                    $e['count'] = 0;
                    $e['first_at'] = $now;
                }
                $s[$id] = $e;
            }

            return $s;
        });
        $this->logger?->warning('Console authentication attempt failed.');
    }

    /** @param list<string> $keys */
    public function recordSuccess(array $keys): void
    {
        $this->mutate(function (array $s) use ($keys): array {
            foreach ($keys as $key) {
                unset($s[$this->id($key)]);
            }

            return $s;
        });
        $this->logger?->info('Console authentication succeeded.');
    }

    /** Réinitialisation des restrictions (commande CLI). */
    public function clear(): void
    {
        $this->mutate(static fn(array $s): array => []);
        $this->logger?->notice('Console authentication throttles were cleared.');
    }

    private function id(string $key): string
    {
        return hash('sha256', $key); // aucun identifiant en clair sur disque
    }

    /** @param callable(array): array $fn */
    private function mutate(callable $fn): array
    {
        $dir = dirname($this->file);
        if (!is_dir($dir)) {
            mkdir($dir, 0700, true);
        }
        $fh = fopen($this->file, 'c+');
        if ($fh === false) {
            throw new \RuntimeException('Stockage anti brute-force inaccessible.');
        }
        flock($fh, LOCK_EX);
        $state = json_decode((string) stream_get_contents($fh), true);
        $state = is_array($state) ? $state : [];

        $cutoff = time() - self::MAX_LOCK - self::WINDOW;
        foreach ($state as $id => $e) {
            if ((int) ($e['seen'] ?? $e['first_at'] ?? 0) < $cutoff && (int) ($e['locked_until'] ?? 0) < time()) {
                unset($state[$id]);
            }
        }

        $state = $fn($state);
        ftruncate($fh, 0);
        rewind($fh);
        fwrite($fh, json_encode($state));
        fflush($fh);
        flock($fh, LOCK_UN);
        fclose($fh);
        @chmod($this->file, 0600);

        return $state;
    }
}
