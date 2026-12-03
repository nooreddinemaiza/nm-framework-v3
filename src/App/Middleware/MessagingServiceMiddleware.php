<?php

declare(strict_types=1);

namespace App\Middleware;

use Closure;
use Core\Exceptions\Http\ServiceNotInstalledException;
use Core\Http\Request;
use Core\Http\Response;
use Core\Middleware\MiddlewareInterface;
use Core\Services\IndependentServiceRegistry;

final class MessagingServiceMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly IndependentServiceRegistry $services
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (!app()->environment()->getBool('DB_ON', false)) {
            throw new ServiceNotInstalledException('Le service de messagerie n\'est pas installé ou activé.');
        }

        if ($this->services->status('messaging') !== 'active') {
            throw new ServiceNotInstalledException('Le service de messagerie n\'est pas actif.');
        }

        return $next($request);
    }
}
