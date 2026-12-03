<?php

declare(strict_types=1);

namespace Core\Http\Session\Handler;

/**
 * Handler de session Redis (multi-serveurs), avec :
 *
 *  - verrouillage par session (équivalent du flock() du handler "files") :
 *    sans lui, deux requêtes simultanées (AJAX) lisent la même donnée et la
 *    dernière à écrire écrase l'autre (perte de flash, de jeton CSRF,
 *    d'état d'authentification...). Le verrou est libéré par compare-and-delete
 *    (script Lua) pour ne jamais supprimer le verrou d'un autre process ;
 *  - validateId() qui vérifie l'EXISTENCE de l'ID en base : indispensable
 *    pour que session.use_strict_mode protège réellement de la fixation de
 *    session (un ID inconnu envoyé par le client est rejeté et remplacé) ;
 *  - échec fermé : si Redis est indisponible, la session ne démarre pas
 *    (pas de repli silencieux vers une session vide qui masquerait la panne) ;
 *  - délai de grâce optionnel à la destruction, pour ne pas casser les
 *    requêtes parallèles en vol pendant une régénération d'ID.
 */
final class RedisSessionHandler implements \SessionHandlerInterface, \SessionUpdateTimestampHandlerInterface
{
    private const UNLOCK_SCRIPT = <<<'LUA'
if redis.call('get', KEYS[1]) == ARGV[1] then
    return redis.call('del', KEYS[1])
end
return 0
LUA;

    private ?string $lockKey = null;
    private ?string $lockToken = null;

    /**
     * @param int $ttl           Durée de vie (s) de la donnée, rafraîchie à chaque écriture.
     *                           À aligner sur idle_timeout.
     * @param int $lockTtl       Durée max (s) d'un verrou (≥ max_execution_time).
     * @param int $lockWaitMs    Attente max (ms) pour obtenir le verrou.
     * @param int $destroyGrace  Secondes pendant lesquelles l'ancienne donnée survit
     *                           après destroy() (0 = suppression immédiate).
     */
    public function __construct(
        private readonly \Redis $redis,
        private readonly int $ttl = 1800,
        private readonly string $prefix = 'sess:',
        private readonly int $lockTtl = 30,
        private readonly int $lockWaitMs = 5000,
        private readonly int $destroyGrace = 0,
    ) {
    }

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        $this->unlock();

        return true;
    }

    public function read(string $id): string|false
    {
        try {
            if (!$this->lock($id)) {
                return false; // échec fermé : verrou introuvable dans le délai
            }

            $data = $this->redis->get($this->prefix . $id);

            return is_string($data) ? $data : '';
        } catch (\RedisException $e) {
            error_log('[session] Redis read failed: ' . $e->getMessage());

            return false;
        }
    }

    public function write(string $id, string $data): bool
    {
        // On n'écrit jamais sans détenir le verrou (sinon écrasement concurrent).
        if ($this->lockKey !== $this->prefix . 'lock:' . $id) {
            return false;
        }

        try {
            return (bool) $this->redis->set($this->prefix . $id, $data, ['EX' => $this->ttl]);
        } catch (\RedisException $e) {
            error_log('[session] Redis write failed: ' . $e->getMessage());

            return false;
        }
    }

    public function destroy(string $id): bool
    {
        try {
            if ($this->destroyGrace > 0) {
                $this->redis->expire($this->prefix . $id, $this->destroyGrace);
            } else {
                $this->redis->del($this->prefix . $id);
            }
        } catch (\RedisException $e) {
            error_log('[session] Redis destroy failed: ' . $e->getMessage());

            return false;
        } finally {
            $this->unlock();
        }

        return true;
    }

    public function gc(int $max_lifetime): int|false
    {
        // Expiration déléguée au TTL natif de Redis.
        return 0;
    }

    /**
     * Appelé par PHP en mode strict : false => PHP ignore l'ID du client et en
     * génère un nouveau. Il faut donc que l'ID existe réellement côté serveur.
     */
    public function validateId(string $id): bool
    {
        if (!preg_match('/^[a-zA-Z0-9,\-]{22,250}$/', $id)) {
            return false;
        }

        try {
            return (bool) $this->redis->exists($this->prefix . $id);
        } catch (\RedisException $e) {
            error_log('[session] Redis validateId failed: ' . $e->getMessage());

            return false;
        }
    }

    public function updateTimestamp(string $id, string $data): bool
    {
        try {
            return (bool) $this->redis->expire($this->prefix . $id, $this->ttl);
        } catch (\RedisException $e) {
            error_log('[session] Redis updateTimestamp failed: ' . $e->getMessage());

            return false;
        }
    }

    // ---- Verrouillage ----

    private function lock(string $id): bool
    {
        $key = $this->prefix . 'lock:' . $id;

        if ($this->lockKey === $key) {
            return true; // déjà détenu par ce process
        }

        $this->unlock();

        $token = bin2hex(random_bytes(16));
        $deadline = microtime(true) + $this->lockWaitMs / 1000;

        do {
            if ($this->redis->set($key, $token, ['NX', 'EX' => $this->lockTtl])) {
                $this->lockKey = $key;
                $this->lockToken = $token;

                return true;
            }
            usleep(50_000);
        } while (microtime(true) < $deadline);

        return false;
    }

    private function unlock(): void
    {
        if ($this->lockKey === null) {
            return;
        }

        try {
            $this->redis->eval(self::UNLOCK_SCRIPT, [$this->lockKey, $this->lockToken], 1);
        } catch (\RedisException $e) {
            error_log('[session] Redis unlock failed: ' . $e->getMessage());
        } finally {
            $this->lockKey = null;
            $this->lockToken = null;
        }
    }
}