<?php

declare(strict_types=1);

namespace Core\Middleware;

use Closure;
use Core\Http\Request;
use Core\Http\Response;

final class CorsMiddleware implements MiddlewareInterface
{
    /**
     * @param list<string> $allowedOrigins Utiliser ['*'] pour tout autoriser.
     * @param list<string> $allowedMethods
     * @param list<string> $allowedHeaders
     */
    public function __construct(
        private readonly array $allowedOrigins = ['*'],
        private readonly array $allowedMethods = [
            'GET',
            'POST',
            'DELETE',
            // 'PUT',
            // 'PATCH',
            // 'OPTIONS'
        ],
        private readonly array $allowedHeaders = ['Content-Type', 'Authorization'],
        private readonly int $maxAge = 86_400,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $origin = $request->header('Origin');

        // Requête préliminaire : on répond directement, sans jamais atteindre la destination finale.
        if ($request->isMethod('OPTIONS')) {
            return $this->withCorsHeaders(new Response('', 204), $origin);
        }

        return $this->withCorsHeaders($next($request), $origin);
    }

    private function withCorsHeaders(Response $response, ?string $origin): Response
    {
        $allowOrigin = $this->resolveAllowedOrigin($origin);

        if ($allowOrigin === null) {
            return $response;
        }

        $response->withHeader('Access-Control-Allow-Origin', $allowOrigin);
        $response->withHeader('Access-Control-Allow-Methods', implode(', ', $this->allowedMethods));
        $response->withHeader('Access-Control-Allow-Headers', implode(', ', $this->allowedHeaders));
        $response->withHeader('Access-Control-Max-Age', (string) $this->maxAge);

        return $response;
    }

    private function resolveAllowedOrigin(?string $origin): ?string
    {
        if (in_array('*', $this->allowedOrigins, true)) {
            return '*';
        }

        return ($origin !== null && in_array($origin, $this->allowedOrigins, true)) ? $origin : null;
    }
}