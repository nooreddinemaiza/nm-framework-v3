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
        $appUrl = trim((string) app()->environment()->get('APP_URL', ''));
        $scheme = parse_url($appUrl, PHP_URL_SCHEME);
        $httpsConfigured = is_string($scheme) && strtolower($scheme) === 'https';

        if (!$request->isSecure() && $httpsConfigured) {
            throw new \Core\Exceptions\Http\BadHttpRequestException("Ce site est accessible uniquement via une connexion HTTPS sécurisée.");
        }

        return $next($request);
    }
}