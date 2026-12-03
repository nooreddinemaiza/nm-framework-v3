<?php

declare(strict_types=1);

namespace Core\Routing;

use Core\Exceptions\Http\NotFoundHttpException;
use InvalidArgumentException;
use LogicException;
use Stringable;

final class UrlGenerator
{
    /** @var array{scheme: string, host: string, port: ?int}|null */
    private ?array $base = null;

    /**
     * @param ?string $baseUrl Origine du site (ex: "https://example.com"), requise pour les URL absolues.
     * @param ?string $signingKey Clé secrète (>= 32 octets) pour les URL signées.
     */
    public function __construct(
        private readonly RouteCollection $routes,
        ?string $baseUrl = null,
        private readonly ?string $signingKey = null,
    ) {
        if ($baseUrl !== null) {
            $parts = parse_url($baseUrl);

            if (
                $parts === false
                || !in_array($parts['scheme'] ?? '', ['http', 'https'], true)
                || !isset($parts['host'])
                || isset($parts['user']) || isset($parts['query']) || isset($parts['fragment'])
                || !in_array($parts['path'] ?? '', ['', '/'], true)
            ) {
                throw new InvalidArgumentException("baseUrl invalide [{$baseUrl}] : attendu http(s)://hôte[:port].");
            }

            $this->base = [
                'scheme' => $parts['scheme'],
                'host' => strtolower($parts['host']),
                'port' => $parts['port'] ?? null,
            ];
        }

        if ($signingKey !== null && strlen($signingKey) < 32) {
            throw new InvalidArgumentException('La clé de signature doit faire au moins 32 octets.');
        }
    }

    /**
     * Génère l'URL d'une route nommée. Les valeurs sont validées contre les contraintes
     * de la route puis encodées (rawurlencode par segment) : un paramètre ne peut ni
     * injecter de "/", "?" ou "#", ni produire une URL que la route refuserait.
     * Les routes à domaine produisent toujours une URL absolue.
     *
     * @param array<string, mixed> $parameters Substitutions ; les paramètres en trop partent en query string.
     *
     * @throws NotFoundHttpException Aucune route sous ce nom.
     * @throws InvalidArgumentException Paramètre manquant ou invalide.
     * @throws LogicException URL absolue demandée sans baseUrl.
     */
    public function generate(string $name, array $parameters = [], bool $absolute = false): string
    {
        [$origin, $relative] = $this->build($name, $parameters, $absolute);

        return $origin . $relative;
    }

    /**
     * URL signée (HMAC-SHA256) avec expiration optionnelle, pour liens de confirmation,
     * désinscription, téléchargements privés… La signature couvre chemin + query string.
     *
     * @param array<string, mixed> $parameters
     * @param ?int $expiresIn Durée de validité en secondes.
     */
    public function signedRoute(string $name, array $parameters = [], ?int $expiresIn = null, bool $absolute = false): string
    {
        $key = $this->requireKey();

        if (array_key_exists('signature', $parameters) || array_key_exists('expires', $parameters)) {
            throw new InvalidArgumentException("Les paramètres [signature] et [expires] sont réservés.");
        }

        if ($expiresIn !== null) {
            if ($expiresIn <= 0) {
                throw new InvalidArgumentException('expiresIn doit être strictement positif.');
            }

            $parameters['expires'] = time() + $expiresIn;
        }

        [$origin, $relative, $host] = $this->build($name, $parameters, $absolute);

        $signature = $this->sign($relative, $host ?? '', $key);

        return $origin . $relative . (str_contains($relative, '?') ? '&' : '?') . 'signature=' . $signature;
    }

    /**
     * Vérifie une URL (absolue ou "chemin?query" tel que reçu) : signature en temps
     * constant, puis expiration. Retourne false si la clé n'est pas configurée.
     *
     * Pour une route à domaine, la signature est liée à l'hôte : fournir l'hôte de la requête
     * ($request->getHost()) quand $url est relative, sinon un lien signé pour tenant-a.example.com
     * serait rejouable sur tenant-b.example.com.
     */
    public function hasValidSignature(string $url, ?string $requestHost = null): bool
    {
        if ($this->signingKey === null) {
            return false;
        }

        $parts = parse_url($url);

        if ($parts === false || !isset($parts['path'])) {
            return false;
        }

        $host = $parts['host'] ?? $requestHost;
        $host = $host === null ? '' : rtrim((string) preg_replace('/:\d{1,5}$/', '', strtolower($host)), '.');

        $relative = $parts['path'] . (isset($parts['query']) ? '?' . $parts['query'] : '');

        if (preg_match('/^(.+)[?&]signature=([a-f0-9]{64})$/D', $relative, $m) !== 1) {
            return false;
        }

        // Une route sans domaine est signée avec un hôte vide ; une route à domaine, avec son hôte réel.
        $valid = hash_equals($this->sign($m[1], '', $this->signingKey), $m[2]);

        if (!$valid && $host !== '') {
            $valid = hash_equals($this->sign($m[1], $host, $this->signingKey), $m[2]);
        }

        if (!$valid) {
            return false;
        }

        parse_str((string) parse_url($m[1], PHP_URL_QUERY), $query);

        if (isset($query['expires'])) {
            return is_string($query['expires']) && ctype_digit($query['expires']) && (int) $query['expires'] >= time();
        }

        return true;
    }

    /**
     * @param array<string, mixed> $parameters
     * @return array{0: string, 1: string, 2: ?string} [origine ("" si relative), chemin + query, hôte de la route ou null]
     */
    private function build(string $name, array $parameters, bool $absolute): array
    {
        $route = $this->routes->getByName($name);

        if ($route === null) {
            throw new NotFoundHttpException("Aucune route nommée [{$name}] n'est enregistrée.");
        }

        $remaining = $parameters;

        $path = $this->substitute($route->getUri(), $route, $name, $remaining, false);
        $path = (string) preg_replace('#/{2,}#', '/', $path);
        $path = $path === '/' ? $path : rtrim($path, '/');

        $host = $route->getDomain() !== null
            ? $this->substitute($route->getDomain(), $route, $name, $remaining, true)
            : null;

        if ($remaining !== []) {
            $path .= '?' . http_build_query($remaining, '', '&', PHP_QUERY_RFC3986);
        }

        $origin = ($absolute || $host !== null) ? $this->origin($host) : '';

        return [$origin, $path, $host];
    }

    /**
     * HMAC avec préfixe de version/séparation de domaine, lié à l'hôte pour les routes à domaine.
     * (Format "v2" : les liens signés émis avec l'ancienne version deviennent invalides.)
     */
    private function sign(string $relative, string $host, string $key): string
    {
        return hash_hmac('sha256', 'url-signature.v2|' . $host . '|' . $relative, $key);
    }

    /**
     * @param array<string, mixed> $remaining
     */
    private function substitute(string $template, Route $route, string $routeName, array &$remaining, bool $isHost): string
    {
        return (string) preg_replace_callback(
            '#\{([a-zA-Z_]\w*)(\?)?\}#',
            function (array $m) use ($route, $routeName, &$remaining, $isHost): string {
                $param = $m[1];
                $optional = ($m[2] ?? '') === '?'; // le groupe 2 est absent de $m s'il n'a pas participé
                $value = $remaining[$param] ?? null;

                if ($value === null) {
                    if ($optional) {
                        return '';
                    }

                    throw new InvalidArgumentException(
                        "Paramètre manquant [{$param}] pour générer l'URL de la route [{$routeName}]."
                    );
                }

                if (!is_scalar($value) && !$value instanceof Stringable) {
                    throw new InvalidArgumentException("Le paramètre [{$param}] doit être un scalaire.");
                }

                $value = (string) $value;
                unset($remaining[$param]);

                if (
                    $value === ''
                    || preg_match('#^(?:' . $route->getConstraint($param) . ')$#D', $value) !== 1
                    || ($isHost && preg_match('/^[A-Za-z0-9.-]+$/D', $value) !== 1)
                ) {
                    throw new InvalidArgumentException(
                        "La valeur du paramètre [{$param}] ne respecte pas la contrainte de la route [{$routeName}]."
                    );
                }

                return $isHost ? $value : implode('/', array_map('rawurlencode', explode('/', $value)));
            },
            $template
        );
    }

    private function origin(?string $host): string
    {
        if ($this->base === null) {
            if ($host === null) {
                throw new LogicException("Impossible de générer une URL absolue : aucun baseUrl n'est configuré.");
            }

            return 'https://' . $host;
        }

        return $this->base['scheme'] . '://' . ($host ?? $this->base['host'])
            . ($this->base['port'] !== null ? ':' . $this->base['port'] : '');
    }

    private function requireKey(): string
    {
        return $this->signingKey ?? throw new LogicException("Aucune clé de signature n'est configurée.");
    }
}