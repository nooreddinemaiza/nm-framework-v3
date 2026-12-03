<?php

declare(strict_types=1);

namespace Core\Middleware;

use Closure;
use Core\Container\Container;
use Core\Http\Request;
use Core\Http\Response;
use Core\Http\Session\Session;
use Core\Http\SessionInterface;

final class SessionMiddleware implements MiddlewareInterface
{
    public function __construct(private readonly Container $container) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->container->has(SessionInterface::class)) $session =  $this->container->get(SessionInterface::class);
        else $session = new Session;
        $session->ageFlashData(); // fait vieillir les flash AVANT que le contrôleur ne s'exécute

        $this->container->instance(SessionInterface::class, $session);
        $this->container->instance(Session::class, $session);

        $request->attributes->set('session', $session);

        $response = $next($request);
        $_SESSION = $session->toStorage();

        return $response;
    }
}
