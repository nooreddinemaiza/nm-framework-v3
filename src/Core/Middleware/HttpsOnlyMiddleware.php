<?php

declare(strict_types=1);

namespace Core\Middleware;

use Closure;
use Core\Http\Request;
use Core\Http\Response;

final class HttpsOnlyMiddleware implements MiddlewareInterface
{
    public function __construct(
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (!$request->isSecure()) {
            throw new \Core\Exceptions\Http\BadHttpRequestException("Ce site est accessible uniquement via une connexion HTTPS sécurisée.");
        }
        return $next($request);
    }
}