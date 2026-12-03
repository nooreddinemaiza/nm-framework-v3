<?php

declare(strict_types=1);

namespace Core\Cache;

use Closure;

interface CacheInterface
{
    public function enabled(): bool;

    public function get(string $key, mixed $default = null): mixed;

    /**
     * @param int|null $ttlSeconds null = pas d'expiration. Une valeur <= 0 supprime la clé.
     */
    public function set(string $key, mixed $value, ?int $ttlSeconds = null): bool;

    public function has(string $key): bool;

    public function delete(string $key): bool;

    public function clear(): bool;

    /**
     * Retourne la valeur en cache si présente, sinon exécute $callback, met son
     * résultat en cache, et le retourne.
     *
     * @param Closure(): mixed $callback
     */
    public function remember(string $key, ?int $ttlSeconds, Closure $callback): mixed;

    /**
     * Incrément atomique. L'échéance existante est conservée (absolue, sans dérive).
     * Une clé absente est créée sans expiration : utiliser set() avant si un TTL est requis.
     */
    public function increment(string $key, int $by = 1): int;

    public function decrement(string $key, int $by = 1): int;

    /**
     * Lecture-modification-écriture ATOMIQUE (verrou exclusif sur la clé).
     *
     * @param Closure(mixed $current, bool $exists): mixed $callback Reçoit la valeur
     *        actuelle (null si absente/expirée) et retourne la nouvelle valeur.
     * @param int|null $ttlSeconds TTL appliqué à l'écriture.
     * @param bool $keepTtl true : conserve l'échéance d'une entrée existante
     *        (le TTL ne s'applique qu'à la création) ; false : l'échéance est
     *        renouvelée à chaque appel.
     *
     * @return mixed La nouvelle valeur.
     */
    public function update(string $key, Closure $callback, ?int $ttlSeconds = null, bool $keepTtl = false): mixed;

    /**
     * Supprime physiquement les entrées expirées. Retourne le nombre de fichiers supprimés.
     */
    public function purgeExpired(): int;
}