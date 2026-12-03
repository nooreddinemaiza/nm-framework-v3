<?php

declare(strict_types=1);

namespace Core\Middleware;

use Closure;
use Core\Http\Request;
use Core\Http\Response;

/**
 * Permet d'utiliser une Closure directement comme middleware, sans avoir
 * à créer une classe dédiée pour une logique ponctuelle.
 *
 * Ex: $route->middleware(function (Request $request, Closure $next): Response {
 *     // ... avant
 *     $response = $next($request);
 *     // ... après
 *     return $response;
 * });
 */
final class ClosureMiddleware implements MiddlewareInterface
{
    public function __construct(private readonly Closure $closure)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        return ($this->closure)($request, $next);
    }
}