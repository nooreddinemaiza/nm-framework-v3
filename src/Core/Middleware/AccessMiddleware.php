<?php

declare(strict_types=1);

namespace Core\Middleware;

use Closure;
use Core\Exceptions\Http\GateException;
use Core\Http\Request;
use Core\Http\Response;
use Core\Http\SessionInterface;
use Core\Security\Auth\AuthManager;
final class AccessMiddleware implements MiddlewareInterface
{

    public function __construct(
        private readonly AuthManager $auth,
        private readonly SessionInterface $session,
        private readonly int $level = 50,
        private readonly string $guard = 'session',

    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (!$this->hasLevel()) {
            if ($this->session->isAuthenticated())
                $this->session->logout();
            if ($request->isJson()) {
                return new \Core\Http\JsonResponse([
                    "sessionExpired" => true,
                ]);
            }

            throw new GateException();

        }

        return $next($request);
    }

    public function hasLevel(): bool
    {
        $user = $this->auth->guard($this->guard)->user();
        if (!$user || !$user->is_active())
            return false;
        if ($user->isSuper())
            return true;
        $highlevel = $user->highestRoleLevel();
        $has_permission = $user->hasPermission("account.login");
        if ($highlevel < $this->level)
            return false;
        if (!$has_permission)
            return false;
        return true;
    }
}