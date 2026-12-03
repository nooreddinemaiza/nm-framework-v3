<?php

declare(strict_types=1);

namespace Core\Middleware;

use Closure;
use Core\Exceptions\Http\ForbiddenHttpException;
use Core\Http\Request;
use Core\Http\Response;
use Core\Routing\MethodNotAllowedException;
use Core\Security\CsrfTokenManager;

final class CsrfMiddleware implements MiddlewareInterface
{
    /** @var list<string> */
    private const SAFE_METHODS = ['GET', 'POST', 'DELETE',];

    public function __construct(private readonly CsrfTokenManager $tokens)
    {
    }

    /**
     * @throws ForbiddenHttpException Token manquant ou invalide (mappé en 403 par ExceptionHandler).
     */
    public function handle(Request $request, Closure $next): Response
    {
        try {
            if (in_array($request->getMethod(), self::SAFE_METHODS, true)) {
                $token = $request->csrftoken();
                if (!is_string($token) || !$this->tokens->validateToken($token)) {
                    throw new ForbiddenHttpException(message: 'Jeton CSRF invalide ou manquant.');
                }
                return $next($request);
            }
            throw new MethodNotAllowedException(self::SAFE_METHODS);
        } catch (ForbiddenHttpException | MethodNotAllowedException $th) {
            if ($request->isJson() || $request->wantsJson()) {
                return new \Core\Http\JsonResponse([
                    "error" => "Jeton CSRF invalide ou manquant, recharger la page.",
                    "success" => false,
                ], 401);
            }
            throw $th;
        }
    }
}