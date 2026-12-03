<?php

declare(strict_types=1);

namespace Core\Http\Cookie;

use Core\Http\Response;
use Core\Security\Signer;

/**
 * Gère les cookies à envoyer dans une réponse HTTP.
 * Permet de définir des cookies simples ou signés.
 */
final class CookieJar
{
    /** @var array<string, Cookie> */
    private array $cookies = [];

    private ?Signer $signer = null;

    public function __construct(?Signer $signer = null)
    {
        $this->signer = $signer;
    }

    /**
     * Configure le signer pour les cookies signés.
     */
    public function setSigner(Signer $signer): self
    {
        $this->signer = $signer;
        return $this;
    }

    /**
     * Ajoute un cookie simple.
     */
    public function set(
        string $name,
        string $value,
        int $expires = 0,
        string $path = '/',
        string $domain = '',
        bool $secure = false,
        bool $httpOnly = true,
        string $sameSite = 'Lax'
    ): self {
        $this->cookies[$name] = new Cookie(
            name: $name,
            value: $value,
            expires: $expires,
            path: $path,
            domain: $domain,
            secure: $secure,
            httpOnly: $httpOnly,
            sameSite: $sameSite
        );

        return $this;
    }

    /**
     * Ajoute un cookie signé.
     * 
     * @throws \RuntimeException Si aucun signer n'est configuré
     */
    public function setSigned(
        string $name,
        string $value,
        int $expires = 0,
        string $path = '/',
        string $domain = '',
        bool $secure = false,
        bool $httpOnly = true,
        string $sameSite = 'Lax'
    ): self {
        if ($this->signer === null) {
            throw new \RuntimeException('No signer configured for CookieJar');
        }

        $signedValue = $this->signer->signValue($value);

        $this->cookies[$name] = new Cookie(
            name: $name,
            value: $signedValue,
            expires: $expires,
            path: $path,
            domain: $domain,
            secure: $secure,
            httpOnly: $httpOnly,
            sameSite: $sameSite
        );

        return $this;
    }

    /**
     * Ajoute un cookie permanent (expire dans 1 an).
     */
    public function setPermanent(
        string $name,
        string $value,
        string $path = '/',
        string $domain = '',
        bool $secure = false,
        bool $httpOnly = true,
        string $sameSite = 'Lax'
    ): self {
        return $this->set(
            name: $name,
            value: $value,
            expires: time() + 365 * 24 * 60 * 60,
            path: $path,
            domain: $domain,
            secure: $secure,
            httpOnly: $httpOnly,
            sameSite: $sameSite
        );
    }

    /**
     * Ajoute un cookie permanent signé.
     * 
     * @throws \RuntimeException Si aucun signer n'est configuré
     */
    public function setPermanentSigned(
        string $name,
        string $value,
        string $path = '/',
        string $domain = '',
        bool $secure = false,
        bool $httpOnly = true,
        string $sameSite = 'Lax'
    ): self {
        return $this->setSigned(
            name: $name,
            value: $value,
            expires: time() + 365 * 24 * 60 * 60,
            path: $path,
            domain: $domain,
            secure: $secure,
            httpOnly: $httpOnly,
            sameSite: $sameSite
        );
    }

    /**
     * Supprime un cookie en le définissant avec une expiration passée.
     */
    public function remove(
        string $name,
        string $path = '/',
        string $domain = ''
    ): self {
        $this->cookies[$name] = new Cookie(
            name: $name,
            value: '',
            expires: time() - 3600,
            path: $path,
            domain: $domain,
            secure: false,
            httpOnly: true,
            sameSite: 'Lax'
        );

        return $this;
    }

    /**
     * Vérifie si un cookie est défini.
     */
    public function has(string $name): bool
    {
        return isset($this->cookies[$name]);
    }

    /**
     * Récupère un cookie.
     */
    public function get(string $name): ?Cookie
    {
        return $this->cookies[$name] ?? null;
    }

    /**
     * Récupère tous les cookies.
     * 
     * @return array<string, Cookie>
     */
    public function all(): array
    {
        return $this->cookies;
    }

    /**
     * Applique tous les cookies à la réponse via les headers Set-Cookie.
     */
    public function apply(Response $response): void
    {
        foreach ($this->cookies as $cookie) {
            $response->withHeader('Set-Cookie', $cookie->toHeaderValue());
        }
    }

    /**
     * Nettoie tous les cookies.
     */
    public function clear(): void
    {
        $this->cookies = [];
    }
}
