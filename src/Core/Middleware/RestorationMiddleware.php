<?php

declare(strict_types=1);

namespace Core\Middleware;

use Closure;
use Core\Exceptions\Http\NotFoundHttpException;
use Core\Http\Request;
use Core\Http\Response;
use Core\Http\SessionInterface;
final class RestorationMiddleware implements MiddlewareInterface
{
    private const string RESTORATION_KEY = "RESTORATION_KEY";
    public function __construct(
        private readonly SessionInterface $session,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (!$this->session->hasTemp(self::RESTORATION_KEY)) {
            throw new NotFoundHttpException();
        }
        return $next($request);
    }
}