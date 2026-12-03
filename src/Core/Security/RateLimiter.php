<?php

declare(strict_types=1);

namespace Core\Security;

use Closure;
use Core\Cache\CacheInterface;
use Core\Exceptions\Http\TooManyRequestsException;
use InvalidArgumentException;

/**
 * Limiteur de débit par fenêtre glissante approximée (« sliding window counter »).
 *
 * - UN SEUL fichier de cache par client et par durée de fenêtre (au lieu de deux),
 *   avec le compteur de la fenêtre courante et celui de la précédente ;
 * - UNE seule opération atomique par requête (consume) : plus de course entre
 *   has()/set()/increment(), donc plus de compteurs perdus ;
 * - pas de rafale x2 à la frontière des fenêtres, contrairement à la fenêtre fixe ;
 * - les requêtes refusées ne sont pas comptées (un client bloqué ne prolonge pas son blocage) ;
 * - l'entrée expire d'elle-même (2 fenêtres après la dernière activité) et est
 *   physiquement supprimée par le nettoyage de FileCache : plus de suppression manuelle.
 */
final class RateLimiter
{
    public function __construct(private readonly CacheInterface $cache)
    {
    }

    /**
     * Enregistre une tentative si la limite n'est pas atteinte (opération atomique).
     */
    public function consume(string $key, int $maxAttempts, int $decaySeconds = 60): RateLimitResult
    {
        $this->assertValid($maxAttempts, $decaySeconds);

        $now = time();
        $windowStart = intdiv($now, $decaySeconds) * $decaySeconds;
        $result = null;

        $this->cache->update(
            $this->stateKey($key, $decaySeconds),
            function (mixed $current) use ($maxAttempts, $decaySeconds, $now, &$result): array {
                $state = $this->normalize($current, $now, $decaySeconds);
                $weighted = $this->weighted($state, $now, $decaySeconds);
                $resetAt = $state['start'] + $decaySeconds;

                if ($weighted < $maxAttempts) {
                    $state['cur']++;
                    $result = new RateLimitResult(true, $maxAttempts, $maxAttempts - $weighted - 1, 0, $resetAt);
                } else {
                    $result = new RateLimitResult(
                        false,
                        $maxAttempts,
                        0,
                        $this->retryAfter($state, $now, $maxAttempts, $decaySeconds),
                        $resetAt,
                    );
                }

                return $state;
            },
            // L'état reste utile jusqu'à la fin de la fenêtre suivante, puis disparaît.
            $windowStart + 2 * $decaySeconds - $now,
        );

        /** @var RateLimitResult $result */
        return $result;
    }

    /**
     * État actuel sans consommer de tentative.
     */
    public function status(string $key, int $maxAttempts, int $decaySeconds = 60): RateLimitResult
    {
        $this->assertValid($maxAttempts, $decaySeconds);

        $now = time();
        $state = $this->normalize($this->cache->get($this->stateKey($key, $decaySeconds)), $now, $decaySeconds);
        $weighted = $this->weighted($state, $now, $decaySeconds);
        $allowed = $weighted < $maxAttempts;

        return new RateLimitResult(
            $allowed,
            $maxAttempts,
            max(0, $maxAttempts - $weighted),
            $allowed ? 0 : $this->retryAfter($state, $now, $maxAttempts, $decaySeconds),
            $state['start'] + $decaySeconds,
        );
    }

    public function tooManyAttempts(string $key, int $maxAttempts, int $decaySeconds = 60): bool
    {
        return !$this->status($key, $maxAttempts, $decaySeconds)->allowed;
    }

    public function clear(string $key, int $decaySeconds = 60): void
    {
        $this->cache->delete($this->stateKey($key, $decaySeconds));
    }

    /**
     * Exécute $callback si sous la limite (cette tentative comprise), sinon lève
     * TooManyRequestsException (mappée en 429 par ExceptionHandler).
     */
    public function attempt(string $key, int $maxAttempts, Closure $callback, int $decaySeconds = 60): mixed
    {
        $result = $this->consume($key, $maxAttempts, $decaySeconds);

        if (!$result->allowed) {
            throw new TooManyRequestsException($result->retryAfter);
        }

        return $callback();
    }

    // ------------------------------------------------------------------
    // Internes
    // ------------------------------------------------------------------

    /**
     * Ramène l'état stocké à la fenêtre courante (fenêtres alignées sur $decay).
     *
     * @return array{start: int, cur: int, prev: int}
     */
    private function normalize(mixed $stored, int $now, int $decay): array
    {
        $start = intdiv($now, $decay) * $decay;
        $fresh = ['start' => $start, 'cur' => 0, 'prev' => 0];

        if (!is_array($stored) || !isset($stored['start'], $stored['cur'], $stored['prev'])) {
            return $fresh;
        }

        $stored = ['start' => (int) $stored['start'], 'cur' => (int) $stored['cur'], 'prev' => (int) $stored['prev']];

        if ($stored['start'] === $start) {
            return $stored;
        }

        if ($stored['start'] === $start - $decay) {
            return ['start' => $start, 'cur' => 0, 'prev' => $stored['cur']];
        }

        return $fresh; // inactif depuis plus d'une fenêtre (ou horloge reculée)
    }

    /**
     * Estimation du nombre de requêtes sur les $decay dernières secondes :
     * précédente pondérée par la part de fenêtre encore « visible » + courante.
     *
     * @param array{start: int, cur: int, prev: int} $state
     */
    private function weighted(array $state, int $now, int $decay): int
    {
        $elapsed = $now - $state['start'];

        return intdiv($state['prev'] * ($decay - $elapsed), $decay) + $state['cur'];
    }

    /**
     * Secondes avant que l'estimation repasse sous la limite (calcul exact, sans boucle).
     *
     * @param array{start: int, cur: int, prev: int} $state
     */
    private function retryAfter(array $state, int $now, int $max, int $decay): int
    {
        $retryAt = null;

        // 1) Dans la fenêtre courante : la part « précédente » décroît avec le temps.
        if ($state['cur'] < $max && $state['prev'] > 0) {
            $q = ($max - $state['cur']) * $decay;
            $offset = max(0, $decay - intdiv($q + $state['prev'] - 1, $state['prev']) + 1);

            if ($offset < $decay) {
                $retryAt = $state['start'] + $offset;
            }
        }

        // 2) Sinon : dans la fenêtre suivante (cur devient prev, cur repart à 0).
        if ($retryAt === null) {
            $prev = $state['cur'];
            $offset = $prev > 0
                ? max(0, $decay - intdiv($max * $decay + $prev - 1, $prev) + 1)
                : 0;

            $retryAt = $state['start'] + $decay + $offset;
        }

        return max(1, $retryAt - $now);
    }

    /**
     * La durée fait partie de la clé : deux middlewares avec des fenêtres différentes
     * ne partagent jamais un état dont l'alignement serait incompatible.
     */
    private function stateKey(string $key, int $decay): string
    {
        return "ratelimiter:{$decay}:{$key}";
    }

    private function assertValid(int $maxAttempts, int $decaySeconds): void
    {
        if ($maxAttempts < 1 || $decaySeconds < 1) {
            throw new InvalidArgumentException('maxAttempts et decaySeconds doivent être >= 1.');
        }
    }
}