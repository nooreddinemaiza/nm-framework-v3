<?php

declare(strict_types=1);

namespace App\Middleware;

use Closure;
use Core\Http\RedirectResponse;
use Core\Http\Request;
use Core\Http\Response;
use Core\Middleware\MiddlewareInterface;

final class InstallationMiddleware implements MiddlewareInterface
{
    public function handle(Request $request, Closure $next): Response
    {
        $env = app()->environment();
        if (!$env->has('APP_INSTALLED')) {
            return new RedirectResponse('/install');
        }
        return $next($request);
    }

}