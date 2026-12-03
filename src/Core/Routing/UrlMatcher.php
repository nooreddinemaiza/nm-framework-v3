<?php

declare(strict_types=1);

namespace Core\Routing;

use Core\Exceptions\Http\NotFoundHttpException;

final class UrlMatcher
{
    private const MAX_PATH_LENGTH = 2048;

    public function __construct(private readonly RouteCollection $routes)
    {
    }

    /**
     * @param ?string $host Hôte de la requête (avec ou sans port) pour le routage par domaine.
     *
     * @throws NotFoundHttpException Aucune route ne correspond (ou chemin invalide).
     * @throws MethodNotAllowedException Le chemin existe, mais pas avec cette méthode.
     */
    public function match(string $method, string $path, ?string $host = null): MatchedRoute
    {
        $method = strtoupper($method);
        $path = $this->normalizePath($path);
        $host = $host === null ? null : $this->normalizeHost($host);

        // HEAD est servi par la route GET si aucune route HEAD explicite n'existe.
        $methods = $method === 'HEAD' ? ['HEAD', 'GET'] : [$method];

        foreach ($methods as $candidate) {
            $matched = $this->find($candidate, $path, $host);

            if ($matched !== null) {
                return $matched;
            }
        }

        $allowed = $this->allowedMethods($methods, $path, $host);

        if ($allowed !== []) {
            throw new MethodNotAllowedException($allowed);
        }

        foreach ($this->routes->getFallbacks() as $fallback) {
            if (!in_array($method, $fallback->getMethods(), true)) {
                continue;
            }

            $params = $fallback->matches($path, $host);

            if ($params !== null) {
                return new MatchedRoute($fallback, $params);
            }
        }

        throw new NotFoundHttpException(sprintf('Aucune route ne correspond à [%s %s].', $method, substr($path, 0, 200)));
    }

    private function find(string $method, string $path, ?string $host): ?MatchedRoute
    {
        foreach ($this->routes->candidates($method, $path) as $route) {
            $params = $route->matches($path, $host);

            if ($params !== null) {
                return new MatchedRoute($route, $params);
            }
        }

        return null;
    }

    /**
     * @param list<string> $tried Méthodes déjà testées.
     * @return list<string>
     */
    private function allowedMethods(array $tried, string $path, ?string $host): array
    {
        $allowed = [];

        foreach ($this->routes->methods() as $other) {
            if (!in_array($other, $tried, true) && $this->find($other, $path, $host) !== null) {
                $allowed[] = $other;
            }
        }

        if (in_array('GET', $allowed, true) && !in_array('HEAD', $allowed, true)) {
            $allowed[] = 'HEAD';
        }

        return $allowed;
    }

    /**
     * Normalise et assainit le chemin avant tout matching :
     *  - longueur bornée, pas de caractères de contrôle / octet nul, UTF-8 valide (brut ET décodé) ;
     *  - "//" réduits à "/", slash final retiré ;
     *  - segments "." et ".." refusés, y compris encodés (protège les routes fourre-tout de type {path} avec ".*").
     */
    private function normalizePath(string $path): string
    {
        if (
            strlen($path) > self::MAX_PATH_LENGTH
            || preg_match('/[\x00-\x1F\x7F]/', $path) === 1
            || preg_match('//u', $path) !== 1
        ) {
            throw new NotFoundHttpException('Chemin de requête invalide.');
        }

        // Les mêmes contrôles sur la forme DÉCODÉE : "%00", "%0a", "%FF" ou "%2e%2e" ne doivent
        // pas passer et arriver décodés dans un paramètre (traversée via une route "{path}" ".*").
        $decoded = rawurldecode($path);

        // "\" (brut ou "%5C") est refusé : il sert de séparateur sous Windows et contourne le contrôle des
        // segments ".." quand un paramètre décodé est ensuite utilisé comme chemin de fichier.
        if (
            preg_match('/[\x00-\x1F\x7F]/', $decoded) === 1
            || preg_match('//u', $decoded) !== 1
            || str_contains($decoded, '\\')
        ) {
            throw new NotFoundHttpException('Chemin de requête invalide.');
        }

        $path = '/' . trim((string) preg_replace('#/{2,}#', '/', $path), '/');
        $dotSegment = '#(?:^|/)\.\.?(?:/|$)#';

        if (preg_match($dotSegment, $path) === 1 || preg_match($dotSegment, $decoded) === 1) {
            throw new NotFoundHttpException('Chemin de requête invalide.');
        }

        return $path;
    }

    /**
     * Retourne null pour un hôte mal formé : une route à domaine ne matchera alors jamais
     * (protège contre les entêtes Host forgés).
     */
    private function normalizeHost(string $host): ?string
    {
        $host = rtrim((string) preg_replace('/:\d{1,5}$/', '', strtolower(trim($host))), '.');

        if ($host === '' || strlen($host) > 253 || preg_match('/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?$/', $host) !== 1) {
            return null;
        }

        return $host;
    }
}