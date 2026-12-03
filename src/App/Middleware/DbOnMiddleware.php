<?php

declare(strict_types=1);

namespace App\Middleware;

use Closure;
use Core\Http\Request;
use Core\Http\Response;
use Core\Http\SessionInterface;
final class DbOnMiddleware implements \Core\Middleware\MiddlewareInterface
{
    /**
     * Clé de session sous laquelle on mémorise l'URL demandée avant redirection
     * vers /connexion, pour pouvoir y renvoyer l'utilisateur après connexion
     * réussie (voir Authentication::redirectAfterLogin()).
     */

    public function __construct(
        private readonly SessionInterface $session,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $on = environment()->getBool('DB_ON');
        if (!$on) {
            throw new \Core\Exceptions\Http\ServiceNotInstalledException('Le service de base de données n\'est pas installé ou activé.');
        }
        return $next($request);
    }
}