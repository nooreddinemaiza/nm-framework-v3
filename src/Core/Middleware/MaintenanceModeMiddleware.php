<?php

declare(strict_types=1);

namespace Core\Middleware;

use App\Services\Installation\InstallationAccessManager;
use App\Services\Installation\ConsoleCredentialsManager;
use App\Services\Installation\InstallationThrottle;
use Closure;
use Core\Http\Request;
use Core\Http\Response;
use Core\Maintenance\MaintenanceMode;
use Core\Security\Signer;
use Core\View\ViewFactory;

final class MaintenanceModeMiddleware implements MiddlewareInterface
{
    private const BYPASS_COOKIE = 'maintenance_bypass';
    private const BYPASS_COOKIE_EXPIRY = 43200; // 12 heures

    public function __construct(
        private readonly MaintenanceMode $maintenance,
        private readonly ViewFactory $factory,
        private readonly ?InstallationAccessManager $installationAccess = null,
        private readonly ?Signer $signer = null,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $path = $request->getPathInfo();
        if ($this->installationAccess?->isInstallationInProgress()) {
            if ($path === '/' && ($to = $this->installationAccess->loginRedirectFor($request))) {
                return Response::redirect($to);
            }
            return $this->createMaintenanceResponse($this->maintenance->data());
        }
        // Si la maintenance n'est pas active, on passe
        if (!$this->maintenance->isActive()) {
            return $next($request);
        }
        // handle() : tient compte de l'expiration (levée automatique à l'échéance)
        if (!$this->maintenance->isEffective()) {
            return $next($request);
        }
        $data = $this->maintenance->data();
        $path = $request->getPathInfo();

        // 1. Vérifier si le chemin est excepté
        if ($this->isExcepted($path, $data['except'] ?? [])) {
            return $next($request);
        }

        $expectedSecret = $data['secret'] ?? null;

        // 2. Vérifier l'URL secrète de contournement. Important : on laisse la requête
        // continuer vers sa destination initiale via $next() au lieu de forcer une
        // redirection vers '/' — sinon un utilisateur visitant "/dashboard?secret=xxx"
        // était toujours renvoyé à la racine et devait re-naviguer manuellement.
        if (is_string($expectedSecret) && $expectedSecret !== '' && $request->query->has('secret')) {
            $providedSecret = (string) $request->query->get('secret');

            if ($providedSecret !== '' && hash_equals($expectedSecret, $providedSecret)) {
                $response = $next($request);
                $this->attachBypassCookie($response, $expectedSecret, $request->isSecure());

                return $response;
            }
        }

        // 3. Vérifier le cookie de contournement posé lors d'une visite précédente.
        // On compare toujours au secret de référence de la config (jamais à une
        // variable dépendant de la query string courante, qui n'existe pas sur la
        // plupart des requêtes et empêchait le cookie de jamais fonctionner).
        if (is_string($expectedSecret) && $expectedSecret !== '' && $this->hasValidBypassCookie($request, $expectedSecret)) {
            return $next($request);
        }

        // 4. Vérifier les IP autorisées
        if ($this->isIpAllowed($request, $data['allowed'] ?? [])) {
            return $next($request);
        }

        // 5. Retourner la page de maintenance
        return $this->createMaintenanceResponse($data);
    }

    /**
     * Vérifie si le chemin est dans la liste des exceptions.
     * Supporte le wildcard "*" (ex: "/webhooks/*").
     *
     * @param list<string> $patterns
     */
    private function isExcepted(string $path, array $patterns): bool
    {
        foreach ($patterns as $pattern) {
            $regex = '#^' . str_replace('\*', '.*', preg_quote($pattern, '#')) . '$#';
            if (preg_match($regex, $path) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Vérifie si l'IP est autorisée.
     *
     * @param list<string> $allowedIps
     */
    private function isIpAllowed(Request $request, array $allowedIps): bool
    {
        if (empty($allowedIps)) {
            return false;
        }

        $clientIp = $request->getClientIp();
        if ($clientIp === null) {
            return false;
        }

        return in_array($clientIp, $allowedIps, true);
    }

    /**
     * Vérifie si le cookie de contournement présenté par le client correspond au
     * secret de référence actuellement configuré (jamais à une valeur issue de la
     * requête courante : le cookie doit rester valide sur toutes les pages, pas
     * seulement celle où "?secret=..." était présent dans l'URL).
     */
    private function hasValidBypassCookie(Request $request, string $expectedSecret): bool
    {
        // Si le cookie est signé, CookieBag a déjà vérifié son intégrité en amont ;
        // on n'a plus qu'à comparer la valeur (le hash du secret) de façon
        // constant-time pour éviter une attaque par timing.
        $cookieValue = $request->cookies->get(self::BYPASS_COOKIE);

        if (!is_string($cookieValue) || $cookieValue === '') {
            return false;
        }

        return hash_equals(hash('sha256', $expectedSecret), $cookieValue);
    }

    /**
     * Pose le cookie de contournement sur la réponse de la page réellement demandée
     * (au lieu de fabriquer une redirection séparée vers '/'), pour que l'accès au
     * secret n'interrompe jamais la navigation prévue par l'utilisateur.
     */
    private function attachBypassCookie(Response $response, string $secret, bool $secure): void
    {
        $hashedSecret = hash('sha256', $secret);
        $expires = time() + self::BYPASS_COOKIE_EXPIRY;

        if ($this->signer !== null) {
            $response->cookies()->setSigner($this->signer);
            $response->cookies()->setSigned(
                name: self::BYPASS_COOKIE,
                value: $hashedSecret,
                expires: $expires,
                path: '/',
                httpOnly: true,
                secure: $secure,
                sameSite: 'Lax'
            );

            return;
        }

        $response->cookies()->set(
            name: self::BYPASS_COOKIE,
            value: $hashedSecret,
            expires: $expires,
            path: '/',
            httpOnly: true,
            secure: $secure,
            sameSite: 'Lax'
        );
    }

    /**
     * Crée la réponse de maintenance.
     *
     * @param array<string, mixed> $data
     */
    private function createMaintenanceResponse(array $data): Response
    {
        $remaining = $this->maintenance->getRemainingSeconds();
        $retry = $remaining !== null ? max(1, $remaining) : (int) ($data['retry'] ?? 60);
        $status = (int) ($data['status'] ?? 503);

        // On ne transmet à la vue que ce qui doit être affiché
        // (surtout pas $data entier : il contient le secret de contournement).
        $viewData = [
            'status' => $status,
            'title' => $data['title'] ?? 'Maintenance en cours',
            'message' => $data['message'] ?? 'Service indisponible.',
            'retryAfter' => $retry,
            'remaining' => $remaining,
            'endsAt' => $data['ends_at'] ?? null,
            'startedAt' => $data['time'] ?? null,
        ];

        $response = new Response($this->factory->renderView('errors.503', $viewData), $status);
        $response->withHeader('Retry-After', (string) $retry);
        $response->withHeader('X-Maintenance', '1');

        return $response;
    }
}
