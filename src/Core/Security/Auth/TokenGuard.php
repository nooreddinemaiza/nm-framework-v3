<?php

declare(strict_types=1);

namespace Core\Security\Auth;

use Core\Http\Request;
use Core\Security\Auth\AuthenticatableInterface;
use Core\Security\Auth\GuardInterface;
use Core\Security\Auth\Jwt\JwtManager;
use Core\Security\Auth\UserProviderInterface;
use Core\Security\Jwt\JwtException;

final class TokenGuard implements GuardInterface
{
    private ?AuthenticatableInterface $user = null;

    private bool $resolved = false;

    public function __construct(
        private readonly Request $request,
        private readonly JwtManager $jwt,
        private readonly UserProviderInterface $provider,
    ) {
    }

    public function check(): bool
    {
        return $this->user() !== null;
    }

    public function user(): ?AuthenticatableInterface
    {
        if ($this->resolved) {
            return $this->user;
        }

        $this->resolved = true;

        $token = $this->bearerToken();

        if ($token === null) {
            return $this->user = null;
        }

        try {
            $claims = $this->jwt->decode($token);
        } catch (JwtException) {
            return $this->user = null;
        }

        $identifier = $claims['sub'] ?? null;

        if ($identifier === null) {
            return $this->user = null;
        }

        return $this->user = $this->provider->retrieveById($identifier);
    }

    public function id(): int|string|null
    {
        return $this->user()?->getAuthIdentifier();
    }

    /**
     * Vérifie des identifiants (ex: email + mot de passe) et positionne l'utilisateur
     * courant sur ce Guard — mais n'émet PAS de token. Utiliser issueToken() séparément
     * pour générer le JWT à renvoyer au client après un attempt() réussi.
     */
    public function attempt(array $credentials): bool
    {
        $user = $this->provider->retrieveByCredentials($credentials);

        if ($user === null || !$this->provider->validateCredentials($user, $credentials)) {
            return false;
        }

        $this->login($user);

        return true;
    }

    public function login(AuthenticatableInterface $user): void
    {
        $this->user     = $user;
        $this->resolved = true;
    }

    /**
     * NOTE : un JWT est auto-porteur et stateless — il ne peut pas être révoqué
     * côté serveur sans un état partagé (ex: liste noire en cache). logout() ici
     * ne réinitialise que l'état en mémoire de CE Guard ; le token émis reste
     * valide auprès de quiconque le présente jusqu'à son expiration naturelle.
     */
    public function logout(): void
    {
        $this->user     = null;
        $this->resolved = true;
    }

    public function issueToken(AuthenticatableInterface $user, ?int $ttlSeconds = null): string
    {
        return $this->jwt->encode(['sub' => $user->getAuthIdentifier()], $ttlSeconds);
    }

    private function bearerToken(): ?string
    {
        $header = $this->request->header('Authorization');

        if ($header === null || !str_starts_with($header, 'Bearer ')) {
            return null;
        }

        return substr($header, 7);
    }
}