<?php

declare(strict_types=1);

namespace Core\Http;

use Core\Http\Cookie\CookieBag;
use Core\Security\CsrfTokenManager;
use Core\Support\Data\Data;

final class Request
{
    public readonly ParameterBag $query;
    public readonly ParameterBag $request;
    public readonly ServerBag $server;
    public readonly HeaderBag $headers;
    public readonly CookieBag $cookies;
    public readonly FileBag $files;

    /** Attributs ajoutés en cours de traitement (ex: paramètres de route par le Router). */
    public readonly ParameterBag $attributes;

    private ?string $content;

    /** @var array<int|string, mixed>|null Corps JSON décodé (mémoïsé). */
    private ?array $json = null;

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $request
     * @param array<string, mixed> $server
     * @param array<string, mixed> $cookies
     * @param array<string, mixed> $files
     * @param array<string, mixed> $attributes
     */
    public function __construct(
        array $query = [],
        array $request = [],
        array $server = [],
        array $cookies = [],
        array $files = [],
        array $attributes = [],
        ?string $content = null,
    ) {
        $this->query = new ParameterBag($query);
        $this->request = new ParameterBag($request);
        $this->server = new ServerBag($server);
        $this->headers = new HeaderBag($this->server->getHeaders());
        $this->cookies = new CookieBag($cookies);
        $this->files = new FileBag($files);
        $this->attributes = new ParameterBag($attributes);
        $this->content = $content;
    }

    /**
     * Construit une Request à partir des superglobales PHP. À appeler une seule fois,
     * au tout début du cycle de vie de la requête (dans public/index.php).
     */
    public static function fromGlobals(): self
    {
        return new self(
            query: $_GET,
            request: $_POST,
            server: $_SERVER,
            cookies: $_COOKIE,
            files: $_FILES,
        );
    }

    public function getMethod(): string
    {
        return strtoupper((string) $this->server->get('REQUEST_METHOD', 'GET'));
    }

    public function isMethod(string $method): bool
    {
        return $this->getMethod() === strtoupper($method);
    }

    /**
     * Chemin de la requête sans query string (ex: "/users/42").
     */
    public function getPathInfo(): string
    {
        $uri = (string) $this->server->get('REQUEST_URI', '/');

        // Forme absolue ("GET http://hôte/chemin") : on retire schéma + autorité.
        if (preg_match('#^[a-z][a-z0-9+.-]*://[^/?\#]*#i', $uri, $m) === 1) {
            $uri = substr($uri, strlen($m[0]));
        }

        // Pas de parse_url() : il renvoie false sur certaines URI mal formées (le routeur servait alors "/"),
        // et lit "//admin/x" comme un hôte. On coupe simplement avant "?" / "#".
        $path = substr($uri, 0, strcspn($uri, '?#'));

        // Les "/" initiaux multiples sont réduits ; un chemin sans "/" initial ("*", "foo") devient "/*", "/foo"
        // et ne correspondra à aucune route plutôt que de retomber silencieusement sur l'accueil.
        return '/' . ltrim($path, '/');
    }

    /**
     * Hôte de la requête (avec port éventuel), en minuscules. Utilisé pour le routage par domaine.
     * X-Forwarded-Host est volontairement ignoré : il n'est fiable que derrière un proxy de
     * confiance, à gérer explicitement (liste de proxys) avant de l'accepter ici.
     */
    public function getHost(): ?string
    {
        $host = $this->server->get('HTTP_HOST') ?: $this->server->get('SERVER_NAME');

        return is_string($host) && $host !== '' ? strtolower($host) : null;
    }

    public function getQueryString(): ?string
    {
        $uri = (string) $this->server->get('REQUEST_URI', '');
        $pos = strpos($uri, '?');

        if ($pos === false) {
            return null;
        }

        $query = substr($uri, $pos + 1);

        return substr($query, 0, strcspn($query, '#'));
    }

    public function query(string $key, mixed $default = null): mixed
    {
        return $this->query->get($key, $default);
    }

    public function input(string $key, mixed $default = null): mixed
    {
        return $this->request->get($key, $default);
    }

    /**
     * Fusionne query string et corps de requête (le corps est prioritaire en cas de collision).
     *
     * @return array<string, mixed>
     */
    public function all(): array
    {
        // "+" garde les clés entières (?0=a) que la décomposition [...] renumérote ; le corps reste prioritaire.
        return $this->request->all() + $this->query->all();
    }
    public function only(array $keys = []): Data
    {
        return (Data::create($this->all()))->only($keys);
    }
    public function file(string $key): UploadedFile|array|null
    {
        return $this->files->get($key);
    }

    public function cookie(string $key, mixed $default = null): mixed
    {
        return $this->cookies->get($key, $default);
    }

    public function header(string $key, ?string $default = null): ?string
    {
        return $this->headers->get($key, $default);
    }

    public function attribute(string $key, mixed $default = null): mixed
    {
        return $this->attributes->get($key, $default);
    }

    public function setAttribute(string $key, mixed $value): self
    {
        $this->attributes->set($key, $value);
        return $this;
    }
    /**
     * Indique si la requête cible un fichier statique (ex: /assets/css/tailwind.css?v=...).
     *
     * La détection se base uniquement sur l'extension du chemin (query string ignorée),
     * ce qui couvre tous les types de fichiers (css, js, images, fonts, etc.).
     */
    public function isFileRequest(): bool
    {
        $path = $this->getPathInfo();

        // Récupère l'extension du chemin (ex: "css", "js", "png").
        // pathinfo() sur un chemin sans extension renvoie null.
        $extension = pathinfo($path, PATHINFO_EXTENSION);

        // Pas d'extension => ce n'est pas une requête de fichier.
        if ($extension === '') {
            return false;
        }

        // Une extension valide ne contient que des lettres/chiffres (ex: "css", "js", "woff2").
        // Cela évite de considérer "/users/42" (pas de ".") ou "/v1.2/users" (extension "2/users")
        // comme des fichiers. pathinfo() ne renvoie que ce qui suit le dernier "." du basename,
        // donc "/v1.2/users" donnerait "2/users" ici — on le rejette via la regex.
        return preg_match('/^[a-z0-9]+$/i', $extension) === 1;
    }
    /**
     * Récupère le token CSRF depuis les emplacements possibles selon le type de requête.
     *
     * Ordre de priorité :
     *  1. Header CsrfTokenManager::HEADER_NAME (AJAX/API)
     *  2. Corps de la requête : champ CsrfTokenManager::INPUT_NAME (formulaire HTML)
     *  3. Query string : même nom de champ
     *  4. Corps JSON : même nom de champ
     *
     * Seules des chaînes non vides sont acceptées : "?_token[]=x" renvoyait un tableau et provoquait un
     * TypeError (500) ; le corps JSON n'est plus décodé quand un token a déjà été trouvé.
     */
    public function csrftoken(): ?string
    {
        $token = $this->header(CsrfTokenManager::HEADER_NAME);

        if ($token !== null && $token !== '') {
            return $token;
        }

        foreach ([$this->request->get(CsrfTokenManager::INPUT_NAME), $this->query->get(CsrfTokenManager::INPUT_NAME)] as $candidate) {
            if (is_string($candidate) && $candidate !== '') {
                return $candidate;
            }
        }

        $candidate = $this->json()[CsrfTokenManager::INPUT_NAME] ?? null;

        return is_string($candidate) && $candidate !== '' ? $candidate : null;
    }

    /**
     * Corps brut de la requête. Lu une seule fois puis mis en cache (php://input
     * n'est lisible qu'une fois en conditions réelles pour les requêtes non-multipart).
     */
    public function getContent(): string
    {
        if ($this->content === null) {
            $this->content = (string) file_get_contents('php://input');
        }

        return $this->content;
    }

    public function isJson(): bool
    {
        return str_contains(strtolower($this->header('Content-Type', '') ?? ''), 'application/json');
    }

    /**
     * Corps JSON décodé (profondeur bornée, mémoïsé : plus de re-décodage à chaque appel).
     *
     * @return array<int|string, mixed>
     */
    public function json(): array
    {
        if ($this->json !== null) {
            return $this->json;
        }

        $decoded = json_decode($this->getContent(), associative: true, depth: 64);

        return $this->json = is_array($decoded) ? $decoded : [];
    }

    public function wantsJson(): bool
    {
        return str_contains(strtolower($this->header('Accept', '') ?? ''), 'application/json');
    }

    public function getClientIp(): ?string
    {
        $ip = $this->server->get('REMOTE_ADDR');
        return is_string($ip) ? $ip : null;
    }

    public function isSecure(): bool
    {
        $https = $this->server->get('HTTPS');

        return $https !== null && $https !== '' && $https !== 'off';
    }
}