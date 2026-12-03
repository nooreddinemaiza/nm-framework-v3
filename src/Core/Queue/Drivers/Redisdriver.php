<?php

declare(strict_types=1);

namespace Core\Queue\Drivers;

use Core\Queue\Contracts\QueueDriverInterface;
use Core\Queue\Exceptions\QueueException;
use Core\Queue\JobPayload;

/**
 * Clés :
 *   queues:{q}            LIST  jobs prêts (LPUSH à gauche, RPOP à droite = FIFO)
 *   queues:{q}:reserved   ZSET  jobs en cours, score = deadline du bail (timestamp)
 *   queues:{q}:delayed    ZSET  jobs différés, score = timestamp de disponibilité
 *   queues:failed         LIST  jobs définitivement échoués
 *   jobs:{id}             HASH  payload complet
 *
 * Toute transition d'état (pop, reclaim, migration des différés) est atomique :
 * un crash du worker ne peut laisser aucun job dans un état intermédiaire.
 *
 * Contrainte : tout job doit avoir un timeout < $leaseSeconds, sinon un autre
 * worker peut reprendre un job encore en cours. Sur les jobs longs, appeler
 * extendLease() périodiquement.
 *
 * Nécessite Redis 2.6+ (Lua) et phpredis 5+.
 */
final class RedisDriver implements QueueDriverInterface
{
    private const PREFIX     = 'queues';
    private const JOB_PREFIX = 'jobs:';
    private const MIN_LEASE  = 30;

    private const POP_LUA = <<<'LUA'
    local queue, reserved, delayed = KEYS[1], KEYS[2], KEYS[3]
    local now, deadline, jobPrefix = tonumber(ARGV[1]), tonumber(ARGV[2]), ARGV[3]

    -- 1. Reclaim : baux expirés -> retour en tête de queue
    for _, id in ipairs(redis.call('ZRANGEBYSCORE', reserved, '-inf', now)) do
        redis.call('ZREM', reserved, id)
        redis.call('LPUSH', queue, id)
    end

    -- 2. Différés arrivés à échéance -> queue prête
    for _, id in ipairs(redis.call('ZRANGEBYSCORE', delayed, '-inf', now)) do
        redis.call('ZREM', delayed, id)
        redis.call('LPUSH', queue, id)
    end

    -- 3. Réservation d'un job dont le payload existe encore
    while true do
        local id = redis.call('RPOP', queue)
        if not id then
            return false
        end
        if redis.call('EXISTS', jobPrefix .. id) == 1 then
            redis.call('ZADD', reserved, deadline, id)
            redis.call('HINCRBY', jobPrefix .. id, 'attempts', 1)
            redis.call('HSET', jobPrefix .. id, 'status', 'processing', 'reserved_at', now)
            return id
        end
        -- Orphelin (payload supprimé) : on l'ignore et on continue
    end
    LUA;

    public function __construct(
        private readonly \Redis $redis,
        private readonly int    $leaseSeconds = 120,
    ) {
        if ($leaseSeconds < self::MIN_LEASE) {
            throw new QueueException(sprintf('leaseSeconds must be >= %d.', self::MIN_LEASE));
        }
    }

    // -------------------------------------------------------------------------
    // QueueDriverInterface
    // -------------------------------------------------------------------------

    public function push(JobPayload $payload, string $queue): string
    {
        $this->redis->multi()
            ->hMSet($this->jobKey($payload->id), $this->fields($payload))
            ->lPush($this->key($queue), $payload->id)
            ->exec();

        return $payload->id;
    }

    public function later(JobPayload $payload, string $queue, int $delaySeconds): string
    {
        $this->redis->multi()
            ->hMSet($this->jobKey($payload->id), $this->fields($payload))
            ->zAdd($this->key($queue, 'delayed'), (float) $payload->availableAt, $payload->id)
            ->exec();

        return $payload->id;
    }

    public function pop(string $queue): ?JobPayload
    {
        $now = time();

        $id = $this->redis->eval(self::POP_LUA, [
            $this->key($queue),
            $this->key($queue, 'reserved'),
            $this->key($queue, 'delayed'),
            $now,
            $now + $this->leaseSeconds,
            self::JOB_PREFIX,
        ], 3);

        if ($id === false || $id === null) {
            return null;
        }

        $data = $this->redis->hGetAll($this->jobKey((string) $id));

        if (empty($data)) {
            // Ne devrait pas arriver : le script vérifie EXISTS. On nettoie quand même.
            $this->redis->zRem($this->key($queue, 'reserved'), (string) $id);
            return null;
        }

        return JobPayload::fromRaw($data);
    }

    /**
     * Prolonge le bail d'un job en cours (jobs longs).
     */
    public function extendLease(JobPayload $payload, ?int $seconds = null): void
    {
        $this->redis->zAdd(
            $this->key($payload->queue, 'reserved'),
            ['XX'],
            (float) (time() + ($seconds ?? $this->leaseSeconds)),
            $payload->id,
        );
    }

    public function acknowledge(JobPayload $payload): void
    {
        $this->redis->multi()
            ->zRem($this->key($payload->queue, 'reserved'), $payload->id)
            ->del($this->jobKey($payload->id))
            ->exec();
    }

    public function release(JobPayload $payload, int $delaySeconds = 0): void
    {
        $tx = $this->redis->multi()
            ->zRem($this->key($payload->queue, 'reserved'), $payload->id)
            ->hMSet($this->jobKey($payload->id), $this->fields($payload));

        if ($delaySeconds > 0) {
            $tx->zAdd($this->key($payload->queue, 'delayed'), (float) (time() + $delaySeconds), $payload->id);
        } else {
            $tx->lPush($this->key($payload->queue), $payload->id);
        }

        $tx->exec();
    }

    public function fail(JobPayload $payload, \Throwable $e): void
    {
        $failed = $payload->withFailedReason(sprintf(
            '[%s] %s in %s:%d',
            get_class($e),
            $e->getMessage(),
            $e->getFile(),
            $e->getLine(),
        ));

        $this->redis->multi()
            ->zRem($this->key($payload->queue, 'reserved'), $payload->id)
            ->hMSet($this->jobKey($payload->id), $this->fields($failed))
            ->lPush(self::PREFIX . ':failed', $payload->id)
            ->exec();
    }

    public function size(string $queue): int
    {
        return (int) $this->redis->lLen($this->key($queue));
    }

    public function flush(string $queue): void
    {
        $this->redis->del(
            $this->key($queue),
            $this->key($queue, 'reserved'),
            $this->key($queue, 'delayed'),
        );
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    /**
     * phpredis n'accepte pas null comme valeur de hash : on les retire.
     *
     * @return array<string, mixed>
     */
    private function fields(JobPayload $payload): array
    {
        return array_filter($payload->toArray(), static fn ($v) => $v !== null);
    }

    private function key(string $queue, string $suffix = ''): string
    {
        $key = self::PREFIX . ':' . $queue;

        return $suffix !== '' ? $key . ':' . $suffix : $key;
    }

    private function jobKey(string $id): string
    {
        return self::JOB_PREFIX . $id;
    }
}