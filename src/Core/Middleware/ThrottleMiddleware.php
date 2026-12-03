<?php

declare(strict_types=1);

namespace Core\Middleware;

use Closure;
use Core\Exceptions\Http\TooManyRequestsException;
use Core\Http\Request;
use Core\Http\Response;
use Core\Security\RateLimiter;
use RuntimeException;

final class ThrottleMiddleware implements MiddlewareInterface
{
    /**
     * @param Closure(Request): (string|null) $keyResolver Par défaut, l'IP cliente.
     * @param string $scope Isole les compteurs entre groupes de routes (ex. « api », « login »).
     * @param bool $failOpen true : si le cache est indisponible, la requête passe
     *                       (le site ne tombe pas à cause du limiteur) ; false : l'erreur remonte.
     */
    public function __construct(
        private readonly RateLimiter $limiter,
        private readonly int $maxAttempts = 120,
        private readonly int $decaySeconds = 60,
        private readonly ?Closure $keyResolver = null,
        private readonly string $scope = 'global',
        private readonly bool $failOpen = true,
    ) {}

    /**
     * @throws TooManyRequestsException Mappée en 429 par ExceptionHandler, Retry-After inclus.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $key = $this->resolveKey($request);

        try {
            // Une seule opération atomique : vérification + comptage.
            $result = $this->limiter->consume($key, $this->maxAttempts, $this->decaySeconds);
        } catch (RuntimeException $e) {
            if (!$this->failOpen) {
                throw $e;
            }

            return $next($request);
        }

        if (!$result->allowed) {
            throw new TooManyRequestsException($result->retryAfter);
        }

        $response = $next($request);

        // withHeader() retourne une nouvelle instance : le résultat doit être réaffecté,
        // sinon les en-têtes sont perdus (c'était le cas avant).
        $response = $response->withHeader('X-RateLimit-Limit', (string) $result->limit);
        $response = $response->withHeader('X-RateLimit-Remaining', (string) $result->remaining);
        $response = $response->withHeader('X-RateLimit-Reset', (string) $result->resetAt);

        return $response;
    }

    private function resolveKey(Request $request): string
    {
        $identity = $this->keyResolver !== null ? ($this->keyResolver)($request) : null;

        // Un résolveur qui retourne null retombe sur l'IP au lieu de provoquer un TypeError.
        $identity ??= $request->getClientIp() ?? 'unknown';

        return $this->scope . ':' . $identity;
    }
}