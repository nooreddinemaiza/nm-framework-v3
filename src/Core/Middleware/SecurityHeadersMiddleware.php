<?php

declare(strict_types=1);

namespace Core\Middleware;

use Closure;
use Core\Http\Request;
use Core\Http\Response;
use Core\Security\SecurityHeaders;

final class SecurityHeadersMiddleware implements MiddlewareInterface
{
    public function __construct(private readonly SecurityHeaders $headers = new SecurityHeaders())
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $this->headers->applyTo($response);

        return $response;
    }
}