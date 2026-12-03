<?php

namespace Core\Http;

use Core\Http\Cookie\Cookie;
use Core\Http\Cookie\CookieJar;

class Response
{
    protected mixed $content;
    protected int $statusCode = 200;
    protected string $statusText = 'OK';
    protected HeaderBag $headers;
    protected CookieJar $cookies;
    protected string $version = '1.1';
    protected ?string $charset = 'UTF-8';

    // Status codes constants
    public const HTTP_CONTINUE = 100;
    public const HTTP_SWITCHING_PROTOCOLS = 101;
    public const HTTP_PROCESSING = 102;
    public const HTTP_EARLY_HINTS = 103;
    public const HTTP_OK = 200;
    public const HTTP_CREATED = 201;
    public const HTTP_ACCEPTED = 202;
    public const HTTP_NON_AUTHORITATIVE_INFORMATION = 203;
    public const HTTP_NO_CONTENT = 204;
    public const HTTP_RESET_CONTENT = 205;
    public const HTTP_PARTIAL_CONTENT = 206;
    public const HTTP_MULTI_STATUS = 207;
    public const HTTP_ALREADY_REPORTED = 208;
    public const HTTP_IM_USED = 226;
    public const HTTP_MULTIPLE_CHOICES = 300;
    public const HTTP_MOVED_PERMANENTLY = 301;
    public const HTTP_FOUND = 302;
    public const HTTP_SEE_OTHER = 303;
    public const HTTP_NOT_MODIFIED = 304;
    public const HTTP_USE_PROXY = 305;
    public const HTTP_RESERVED = 306;
    public const HTTP_TEMPORARY_REDIRECT = 307;
    public const HTTP_PERMANENTLY_REDIRECT = 308;
    public const HTTP_BAD_REQUEST = 400;
    public const HTTP_UNAUTHORIZED = 401;
    public const HTTP_PAYMENT_REQUIRED = 402;
    public const HTTP_FORBIDDEN = 403;
    public const HTTP_NOT_FOUND = 404;
    public const HTTP_METHOD_NOT_ALLOWED = 405;
    public const HTTP_NOT_ACCEPTABLE = 406;
    public const HTTP_PROXY_AUTHENTICATION_REQUIRED = 407;
    public const HTTP_REQUEST_TIMEOUT = 408;
    public const HTTP_CONFLICT = 409;
    public const HTTP_GONE = 410;
    public const HTTP_LENGTH_REQUIRED = 411;
    public const HTTP_PRECONDITION_FAILED = 412;
    public const HTTP_REQUEST_ENTITY_TOO_LARGE = 413;
    public const HTTP_REQUEST_URI_TOO_LONG = 414;
    public const HTTP_UNSUPPORTED_MEDIA_TYPE = 415;
    public const HTTP_REQUESTED_RANGE_NOT_SATISFIABLE = 416;
    public const HTTP_EXPECTATION_FAILED = 417;
    public const HTTP_I_AM_A_TEAPOT = 418;
    public const HTTP_MISDIRECTED_REQUEST = 421;
    public const HTTP_UNPROCESSABLE_ENTITY = 422;
    public const HTTP_LOCKED = 423;
    public const HTTP_FAILED_DEPENDENCY = 424;
    public const HTTP_TOO_EARLY = 425;
    public const HTTP_UPGRADE_REQUIRED = 426;
    public const HTTP_PRECONDITION_REQUIRED = 428;
    public const HTTP_TOO_MANY_REQUESTS = 429;
    public const HTTP_REQUEST_HEADER_FIELDS_TOO_LARGE = 431;
    public const HTTP_UNAVAILABLE_FOR_LEGAL_REASONS = 451;
    public const HTTP_INTERNAL_SERVER_ERROR = 500;
    public const HTTP_NOT_IMPLEMENTED = 501;
    public const HTTP_BAD_GATEWAY = 502;
    public const HTTP_SERVICE_UNAVAILABLE = 503;
    public const HTTP_GATEWAY_TIMEOUT = 504;
    public const HTTP_VERSION_NOT_SUPPORTED = 505;
    public const HTTP_VARIANT_ALSO_NEGOTIATES_EXPERIMENTAL = 506;
    public const HTTP_INSUFFICIENT_STORAGE = 507;
    public const HTTP_LOOP_DETECTED = 508;
    public const HTTP_NOT_EXTENDED = 510;
    public const HTTP_NETWORK_AUTHENTICATION_REQUIRED = 511;

    protected static array $statusTexts = [
        100 => 'Continue',
        101 => 'Switching Protocols',
        102 => 'Processing',
        103 => 'Early Hints',
        200 => 'OK',
        201 => 'Created',
        202 => 'Accepted',
        203 => 'Non-Authoritative Information',
        204 => 'No Content',
        205 => 'Reset Content',
        206 => 'Partial Content',
        207 => 'Multi-Status',
        208 => 'Already Reported',
        226 => 'IM Used',
        300 => 'Multiple Choices',
        301 => 'Moved Permanently',
        302 => 'Found',
        303 => 'See Other',
        304 => 'Not Modified',
        305 => 'Use Proxy',
        307 => 'Temporary Redirect',
        308 => 'Permanent Redirect',
        400 => 'Bad Request',
        401 => 'Unauthorized',
        402 => 'Payment Required',
        403 => 'Forbidden',
        404 => 'Not Found',
        405 => 'Method Not Allowed',
        406 => 'Not Acceptable',
        407 => 'Proxy Authentication Required',
        408 => 'Request Timeout',
        409 => 'Conflict',
        410 => 'Gone',
        411 => 'Length Required',
        412 => 'Precondition Failed',
        413 => 'Payload Too Large',
        414 => 'URI Too Long',
        415 => 'Unsupported Media Type',
        416 => 'Range Not Satisfiable',
        417 => 'Expectation Failed',
        418 => 'I\'m a teapot',
        421 => 'Misdirected Request',
        422 => 'Unprocessable Entity',
        423 => 'Locked',
        424 => 'Failed Dependency',
        425 => 'Too Early',
        426 => 'Upgrade Required',
        428 => 'Precondition Required',
        429 => 'Too Many Requests',
        431 => 'Request Header Fields Too Large',
        451 => 'Unavailable For Legal Reasons',
        500 => 'Internal Server Error',
        501 => 'Not Implemented',
        502 => 'Bad Gateway',
        503 => 'Service Unavailable',
        504 => 'Gateway Timeout',
        505 => 'HTTP Version Not Supported',
        506 => 'Variant Also Negotiates',
        507 => 'Insufficient Storage',
        508 => 'Loop Detected',
        510 => 'Not Extended',
        511 => 'Network Authentication Required',
    ];

    /**
     * @param array<string, string|list<string>> $headers
     */
    public function __construct(mixed $content = '', int $status = 200, array $headers = [])
    {
        $this->setContent($content);
        $this->setStatusCode($status);
        // strict : refuse CR/LF/NUL dans les entêtes de réponse (injection d'entêtes, ex: Location forgé).
        $this->headers = new HeaderBag($headers, strict: true);
        $this->cookies = new CookieJar();

        // Set default headers
        if (!$this->headers->has('Content-Type')) {
            $this->headers->set('Content-Type', 'text/html; charset=' . $this->charset);
        }
    }

    /**
     * Factory method for creating Response instances
     */
    public static function create(mixed $content = '', int $status = 200, array $headers = []): self
    {
        return new self($content, $status, $headers);
    }

    /**
     * Create a JSON response
     */
    public static function json(mixed $data, int $status = 200, array $headers = []): self
    {
        $response = new self('', $status, $headers);
        return $response->setJson($data);
    }

    /**
     * Create a redirect response
     */
    public static function redirect(string $url, int $status = 302, array $headers = []): self
    {
        $response = new self('', $status, $headers);
        return $response->withHeader('Location', $url);
    }

    /**
     * Create a view response (HTML)
     */
    public static function view(string $content, int $status = 200, array $headers = []): self
    {
        $response = new self($content, $status, $headers);
        return $response->withHeader('Content-Type', 'text/html; charset=UTF-8');
    }

    // === Content Methods ===

    public function setContent(mixed $content): self
    {
        $this->content = $content;
        return $this;
    }

    public function getContent(): mixed
    {
        return $this->content;
    }

    public function setJson(mixed $data): self
    {
        // HEX_* : "<", "&", "'" et '"' sont échappés en séquences Unicode, ce qui reste du JSON valide mais neutralise
        // une éventuelle réinjection de la réponse dans une page HTML ou un attribut.
        $this->content = json_encode(
            $data,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        );
        $this->headers->set('Content-Type', 'application/json; charset=' . $this->charset);
        return $this;
    }

    public function appendContent(mixed $content): self
    {
        $this->content .= $content;
        return $this;
    }

    public function prependContent(mixed $content): self
    {
        $this->content = $content . $this->content;
        return $this;
    }

    // === Status Methods ===

    public function setStatusCode(int $code, ?string $text = null): self
    {
        if ($code < 100 || $code > 599) {
            throw new \InvalidArgumentException("Code de statut HTTP invalide [{$code}].");
        }

        $this->statusCode = $code;
        $this->statusText = $text ?: (self::$statusTexts[$code] ?? 'Unknown');
        return $this;
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    public function getStatusText(): string
    {
        return $this->statusText;
    }

    public function isSuccessful(): bool
    {
        return $this->statusCode >= 200 && $this->statusCode < 300;
    }

    public function isRedirection(): bool
    {
        return $this->statusCode >= 300 && $this->statusCode < 400;
    }

    public function isClientError(): bool
    {
        return $this->statusCode >= 400 && $this->statusCode < 500;
    }

    public function isServerError(): bool
    {
        return $this->statusCode >= 500 && $this->statusCode < 600;
    }

    public function isError(): bool
    {
        return $this->isClientError() || $this->isServerError();
    }

    public function isOk(): bool
    {
        return $this->statusCode === 200;
    }

    public function isForbidden(): bool
    {
        return $this->statusCode === 403;
    }

    public function isNotFound(): bool
    {
        return $this->statusCode === 404;
    }

    public function isEmpty(): bool
    {
        return in_array($this->statusCode, [204, 304], true);
    }

    // === Header Methods (délégation à HeaderBag) ===

    public function withHeader(string $key, mixed $value, bool $replace = true): self
    {
        $this->headers->set($key, (string) $value, $replace);
        return $this;
    }

    /**
     * Alias conservé pour compatibilité avec l'ancienne API.
     */
    public function setHeader(string $key, mixed $value): self
    {
        return $this->withHeader($key, $value, true);
    }

    public function addHeader(string $key, mixed $value): self
    {
        return $this->withHeader($key, $value, false);
    }

    public function getHeader(string $key, mixed $default = null): mixed
    {
        return $this->headers->get($key, $default);
    }

    public function getHeaderAll(string $key): array
    {
        return $this->headers->getAll($key);
    }

    public function hasHeader(string $key): bool
    {
        return $this->headers->has($key);
    }

    public function removeHeader(string $key): self
    {
        $this->headers->remove($key);
        return $this;
    }

    public function setHeaders(array $headers): self
    {
        foreach ($headers as $key => $value) {
            $this->withHeader($key, $value);
        }
        return $this;
    }

    public function getHeaders(): array
    {
        return $this->headers->all();
    }

    public function headers(): HeaderBag
    {
        return $this->headers;
    }

    // === Cookie Methods (délégation à CookieJar) ===

    public function setCookie(
        string $name,
        string $value = '',
        int $expire = 0,
        string $path = '/',
        string $domain = '',
        bool $secure = false,
        bool $httpOnly = true,
        string $sameSite = 'Lax'
    ): self {
        $this->cookies->set($name, $value, $expire, $path, $domain, $secure, $httpOnly, $sameSite);
        return $this;
    }

    public function expireCookie(string $name, string $path = '/', string $domain = ''): self
    {
        $this->cookies->remove($name, $path, $domain);
        return $this;
    }

    public function getCookie(string $name): ?Cookie
    {
        return $this->cookies->get($name);
    }

    public function hasCookie(string $name): bool
    {
        return $this->cookies->has($name);
    }

    /**
     * Note: CookieJar ne fournit pas de suppression "silencieuse" ; on utilise
     * remove() qui pose un cookie d'expiration, cohérent avec expireCookie().
     */
    public function removeCookie(string $name): self
    {
        $this->cookies->remove($name);
        return $this;
    }

    /**
     * @return array<string, Cookie>
     */
    public function getCookies(): array
    {
        return $this->cookies->all();
    }

    public function cookies(): CookieJar
    {
        return $this->cookies;
    }

    // === Content Type Helpers ===

    public function withContentType(string $contentType): self
    {
        return $this->withHeader('Content-Type', $contentType);
    }

    public function asJson(): self
    {
        return $this->withHeader('Content-Type', 'application/json; charset=' . $this->charset);
    }

    public function asXml(): self
    {
        return $this->withHeader('Content-Type', 'application/xml; charset=' . $this->charset);
    }

    public function asHtml(): self
    {
        return $this->withHeader('Content-Type', 'text/html; charset=' . $this->charset);
    }

    public function asText(): self
    {
        return $this->withHeader('Content-Type', 'text/plain; charset=' . $this->charset);
    }

    // === Cache Methods ===

    public function setMaxAge(int $seconds): self
    {
        return $this->withHeader('Cache-Control', 'max-age=' . $seconds);
    }

    public function setPrivate(): self
    {
        return $this->withHeader('Cache-Control', 'private');
    }

    public function setPublic(): self
    {
        return $this->withHeader('Cache-Control', 'public');
    }

    public function setNoCache(): self
    {
        return $this->withHeader('Cache-Control', 'no-cache, no-store, must-revalidate');
    }

    public function setEtag(string $etag, bool $weak = false): self
    {
        $etag = $weak ? 'W/"' . $etag . '"' : '"' . $etag . '"';
        return $this->withHeader('ETag', $etag);
    }

    public function setLastModified(\DateTimeInterface $date): self
    {
        return $this->withHeader('Last-Modified', $date->format('D, d M Y H:i:s') . ' GMT');
    }

    public function setExpires(\DateTimeInterface $date): self
    {
        return $this->withHeader('Expires', $date->format('D, d M Y H:i:s') . ' GMT');
    }

    // === Security Headers ===

    /**
     * @param ?string $contentSecurityPolicy Valeur de Content-Security-Policy (aucune par défaut : elle dépend de l'application).
     * @param bool $hsts Ajoute Strict-Transport-Security : à n'activer que pour des réponses servies en HTTPS.
     */
    public function withSecurityHeaders(?string $contentSecurityPolicy = null, bool $hsts = false): self
    {
        $this
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('X-Frame-Options', 'DENY')
            // "0" : le filtre XSS des navigateurs est obsolète et "1; mode=block" a lui-même introduit des failles.
            ->withHeader('X-XSS-Protection', '0')
            ->withHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->withHeader('Cross-Origin-Opener-Policy', 'same-origin')
            ->withHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        if ($contentSecurityPolicy !== null) {
            $this->withHeader('Content-Security-Policy', $contentSecurityPolicy);
        }

        if ($hsts) {
            $this->withHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $this;
    }

    /**
     * Access-Control-Allow-Origin n'accepte qu'UNE origine (ou "*") : l'ancien implode(', ') produisait
     * une valeur invalide que les navigateurs rejettent. Avec plusieurs origines autorisées, passer
     * l'en-tête Origin de la requête ; si elle n'est pas dans la liste, aucun en-tête CORS n'est émis.
     *
     * @param list<string> $origins
     *
     * @throws \InvalidArgumentException "*" combiné aux credentials (interdit par la spécification).
     */
    public function withCors(
        array $origins = ['*'],
        array $methods = ['GET', 'POST'],
        array $headers = [],
        ?string $requestOrigin = null,
        bool $credentials = false,
    ): self {
        if (in_array('*', $origins, true)) {
            if ($credentials) {
                throw new \InvalidArgumentException("CORS : l'origine '*' est incompatible avec les credentials.");
            }

            $allowed = '*';
        } else {
            $this->withHeader('Vary', 'Origin', false);

            $allowed = match (true) {
                $requestOrigin !== null && in_array($requestOrigin, $origins, true) => $requestOrigin,
                $requestOrigin === null && count($origins) === 1 => $origins[0],
                default => null,
            };

            if ($allowed === null) {
                return $this;
            }
        }

        $this->withHeader('Access-Control-Allow-Origin', $allowed);
        $this->withHeader('Access-Control-Allow-Methods', implode(', ', $methods));

        if (!empty($headers)) {
            $this->withHeader('Access-Control-Allow-Headers', implode(', ', $headers));
        }

        if ($credentials) {
            $this->withHeader('Access-Control-Allow-Credentials', 'true');
        }

        return $this;
    }

    // === Response Preparation ===

    /**
     * @param ?Request $request Si fournie et de méthode HEAD, le corps est supprimé (Content-Length conservé) :
     *        le Router sert HEAD via la route GET, qui renvoyait sinon un corps complet.
     */
    public function prepare(?Request $request = null): self
    {
        // Set content length if not already set
        if (!$this->headers->has('Content-Length') && !$this->headers->has('Transfer-Encoding')) {
            $content = $this->getContent();
            if ($content !== null) {
                $contentToSend = is_array($content) ? reset($content) : $content;
                $this->headers->set('Content-Length', (string) strlen((string) $contentToSend));
            }
        }

        // Remove content for certain status codes
        if ($this->isEmpty() || $this->statusCode < 200) {
            $this->setContent('');
            $this->headers->remove('Content-Type');
            $this->headers->remove('Content-Length');
        }

        if ($request !== null && $request->isMethod('HEAD')) {
            $this->setContent('');
        }

        return $this;
    }

    // === Send Response ===

    public function send(): void
    {
        $this->sendHeaders();
        $this->sendContent();

        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }
    }

    public function sendHeaders(): self
    {
        if (headers_sent()) {
            return $this;
        }

        // Send status line
        header(sprintf('HTTP/%s %s %s', $this->version, $this->statusCode, $this->statusText), true, $this->statusCode);

        // Send headers
        foreach ($this->headers->all() as $name => $values) {
            foreach ($values as $value) {
                header($name . ': ' . $value, false);
            }
        }

        // Send cookies
        foreach ($this->cookies->all() as $cookie) {
            header('Set-Cookie: ' . $cookie->toHeaderValue(), false);
        }

        return $this;
    }

    public function sendContent(): self
    {
        $contentToSend = is_array($this->content) ? reset($this->content) : $this->content;
        echo $contentToSend;

        return $this;
    }

    // === Utility Methods ===

    public function getCharset(): ?string
    {
        return $this->charset;
    }

    public function setCharset(string $charset): self
    {
        $this->charset = $charset;
        return $this;
    }

    public function getVersion(): string
    {
        return $this->version;
    }

    public function setVersion(string $version): self
    {
        $this->version = $version;
        return $this;
    }

    // === Magic Methods ===

    public function __toString(): string
    {
        return (string) $this->content;
    }

    public function __debugInfo(): array
    {
        return [
            'statusCode' => $this->statusCode,
            'statusText' => $this->statusText,
            'headers' => $this->headers->all(),
            'cookies' => $this->cookies->all(),
            'content' => $this->content,
            'charset' => $this->charset,
            'version' => $this->version,
        ];
    }

    // === Static Helpers ===

    public static function getStatusTxt(int $code): string
    {
        return self::$statusTexts[$code] ?? 'Unknown';
    }

    public static function isValidStatusCode(int $code): bool
    {
        return isset(self::$statusTexts[$code]);
    }
}