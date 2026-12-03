<?php

declare(strict_types=1);

namespace Core\Middleware;

use Closure;
use Core\Exceptions\Http\ForbiddenHttpException;
use Core\Http\Request;
use Core\Http\Response;
use Core\Security\Authorization\Gate;

/**
 * Protège une route derrière une ability du Gate (typiquement une permission,
 * ex: 'users.edit'). À utiliser APRÈS AuthMiddleware, qui garantit déjà que
 * l'utilisateur est connecté.
 *
 * Usage (à adapter à votre définition de routes) :
 *
 *   Route::get('/admin/users', [UsersController::class, 'index'])
 *        ->middleware(new PermissionMiddleware($gate, 'users.view'));
 */
final class PermissionMiddleware  implements MiddlewareInterface
{
    public function __construct(
        private readonly Gate $gate,
        private readonly string $ability,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (!$this->gate->has($this->ability)) {
            throw new ForbiddenHttpException("Permission inconnue : [{$this->ability}].");
        }

        $this->gate->authorize($this->ability);

        return $next($request);
    }
}