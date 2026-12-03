<?php

declare(strict_types=1);

namespace Core\Http\Session;

use Core\Support\Data\Data;

/**
 * Stockage de variables temporaires (avec expiration) basé sur `Data`.
 *
 * Chaque entrée est conservée en interne sous la forme :
 *
 *   ['value' => mixed, 'expires_at' => int]
 *
 * ce qui permet de stocker des variables temporaires de n'importe quel
 * type (scalaire, tableau, objet sérialisable...) tout en bénéficiant :
 *
 *  - de la notation pointée pour les clés imbriquées (ex: "wizard.step")
 *  - des accès typés robustes de Data (asInt, asBool, asArray, asFloat,
 *    asString) via values()->asXxx(), au lieu de vérifications manuelles
 *  - des méthodes de collection (filter, map, where...) via values()
 *
 * Cette classe ne connaît pas $_SESSION : elle est hydratée depuis (et
 * resynchronisée vers) le tableau brut stocké par Session, via raw()
 * et fromRaw(). Elle reste donc testable indépendamment de la session PHP.
 */
final class SessionTempStore
{
    private Data $store;

    public function __construct(array $raw = [], private readonly string $delimiter = '.')
    {
        $this->store = new Data($raw, $delimiter);
    }

    /**
     * Reconstruit un store à partir du tableau brut persisté
     * (ex: $_SESSION['_temp']).
     */
    public static function fromRaw(array $raw, string $delimiter = '.'): self
    {
        return new self($raw, $delimiter);
    }

    /**
     * Enregistre une variable temporaire avec sa durée de vie (en secondes).
     */
    public function set(string $key, mixed $value, int $ttl = 300): static
    {
        $this->store->set($key, [
            'value' => $value,
            'expires_at' => time() + $ttl,
        ]);

        return $this;
    }

    /**
     * Récupère une variable temporaire encore valide. Si elle est expirée,
     * elle est supprimée à la volée et $default est retourné.
     */
    public function get(string $key, mixed $default = null): mixed
    {
        $entry = $this->store->get($key);

        if (!$this->isTempEntry($entry)) {
            return $default;
        }

        if ($this->isExpired($entry)) {
            $this->store->remove($key);

            return $default;
        }

        return $entry['value'];
    }

    /**
     * Récupère puis supprime immédiatement la variable ("consommation unique").
     */
    public function pull(string $key, mixed $default = null): mixed
    {
        $value = $this->get($key, $default);
        $this->forget($key);

        return $value;
    }

    public function has(string $key): bool
    {
        static $missing;
        $missing ??= new \stdClass();

        return $this->get($key, $missing) !== $missing;
    }

    public function forget(string $key): static
    {
        $this->store->remove($key);

        return $this;
    }

    /**
     * Prolonge (ou raccourcit) la durée de vie d'une variable encore valide.
     * Sans $ttl, la durée restante initiale est simplement reconduite.
     */
    public function touch(string $key, ?int $ttl = null): bool
    {
        $entry = $this->store->get($key);

        if (!$this->isTempEntry($entry) || $this->isExpired($entry)) {
            return false;
        }

        $entry['expires_at'] = time() + ($ttl ?? max(0, $entry['expires_at'] - time()));
        $this->store->set($key, $entry);

        return true;
    }

    /**
     * Temps restant en secondes avant expiration, ou null si absente/expirée.
     */
    public function remaining(string $key): ?int
    {
        $entry = $this->store->get($key);

        if (!$this->isTempEntry($entry) || $this->isExpired($entry)) {
            return null;
        }

        return max(0, $entry['expires_at'] - time());
    }

    /**
     * Supprime toutes les entrées de premier niveau expirées.
     * Retourne le nombre d'entrées supprimées.
     */
    public function purgeExpired(): int
    {
        $count = 0;

        foreach ($this->store->all() as $key => $entry) {
            if ($this->isTempEntry($entry) && $this->isExpired($entry)) {
                $this->store->remove((string) $key);
                $count++;
            }
        }

        return $count;
    } /**
      * Supprime toutes les entrées de premier niveau.
      * Retourne le nombre d'entrées supprimées.
      */
    public function clear(): int
    {
        $count = 0;

        foreach ($this->store->all() as $key => $entry) {
            if ($this->isTempEntry($entry)) {
                $this->store->remove((string) $key);
                $count++;
            }
        }

        return $count;
    }

    /**
     * Vue "propre" des valeurs encore valides, sous forme de Data : permet
     * d'utiliser toute l'API de Data (asInt, asBool, asArray, filter,
     * map, where, only, except...) directement sur les variables temporaires.
     *
     * Il s'agit d'un instantané en lecture : le modifier n'affecte pas
     * ce store (repassez par set()/forget() pour écrire).
     */
    public function values(): Data
    {
        $this->purgeExpired();

        $fresh = [];
        foreach ($this->store->all() as $key => $entry) {
            $fresh[$key] = $this->isTempEntry($entry) ? $entry['value'] : $entry;
        }

        return new Data($fresh, $this->delimiter);
    }

    public function count(): int
    {
        return $this->values()->count();
    }

    public function isEmpty(): bool
    {
        return $this->count() === 0;
    }

    /**
     * Tableau brut (avec métadonnées d'expiration), à persister tel quel
     * (ex: $_SESSION['_temp'] = $store->raw()).
     */
    public function raw(): array
    {
        return $this->store->all();
    }

    private function isTempEntry(mixed $entry): bool
    {
        return is_array($entry)
            && array_key_exists('value', $entry)
            && array_key_exists('expires_at', $entry);
    }

    private function isExpired(array $entry): bool
    {
        return time() > $entry['expires_at'];
    }
}