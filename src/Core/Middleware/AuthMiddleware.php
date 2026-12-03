<?php

declare(strict_types=1);

namespace Core\Middleware;

use Closure;
use Core\Http\Request;
use Core\Http\Response;
use Core\Http\SessionInterface;
use Core\Security\Auth\AuthManager;
final class AuthMiddleware implements MiddlewareInterface
{
    /**
     * Clé de session sous laquelle on mémorise l'URL demandée avant redirection
     * vers /connexion, pour pouvoir y renvoyer l'utilisateur après connexion
     * réussie (voir Authentication::redirectAfterLogin()).
     */
    public const INTENDED_URL_SESSION_KEY = 'url.intended';

    public function __construct(
        private readonly AuthManager $auth,
        private readonly SessionInterface $session,
        private readonly string $guard = 'session',
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (!$this->auth->guard($this->guard)->check()) {
            $this->rememberIntendedUrl($request);

            if ($request->isJson() || $request->wantsJson()) {
                return new \Core\Http\JsonResponse([
                    "sessionExpired" => true,
                    "success" => false,
                ], 401);
            }

            return Response::redirect('/connexion');
        }

        // Fixe le guard courant pour que $auth->user() dans le contrôleur
        // pointe sur le bon guard sans le repréciser.
        $this->auth->setDefault($this->guard);

        return $next($request);
    }
    /**
     * Mémorise le chemin demandé (avec sa query string) pour que la page de
     * connexion puisse y rediriger l'utilisateur après succès.
     *
     * Uniquement pour les GET : une requête POST/PUT/DELETE bloquée par ce
     * middleware ne doit jamais être "rejouée" automatiquement après connexion
     * (on redirigerait vers une URL qui attend un corps de requête absent).
     */
    private function rememberIntendedUrl(Request $request): void
    {
        $url = $request->getPathInfo();
        if (!$request->isMethod('GET') || $request->isJson() || $request->wantsJson() || $request->isFileRequest()) {
            return;
        }

        $query = $request->getQueryString();

        if ($query !== null && $query !== '') {
            $url .= '?' . $query;
        }
        $this->session->set(self::INTENDED_URL_SESSION_KEY, $url);
    }
}