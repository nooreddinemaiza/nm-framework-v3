<?php

declare(strict_types=1);

namespace Core\Security\Auth;

use Core\Http\Request;

final class TokenGuard implements GuardInterface
{
    private ?AuthenticatableInterface $user = null;
    private bool $resolved = false;

    public function __construct(
        private readonly Request $request,
        private readonly UserProviderInterface $provider,
        private readonly string $headerName = 'Authorization',
        private readonly string $queryParam = 'api_token',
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
        $token = $this->extractToken();

        if ($token === null) {
            return $this->user = null;
        }

        // Le provider doit savoir résoudre un utilisateur à partir d'un token
        // (ex: colonne api_token en base, hashée idéalement).
        $user = $this->provider->retrieveByCredentials(['api_token' => $token]);

        return $this->user = $user;
    }

    public function id(): int|string|null
    {
        return $this->user()?->getAuthIdentifier();
    }

    public function attempt(array $credentials): bool
    {
        // Un TokenGuard ne "login" pas via credentials email/password :
        // le token est déjà la preuve d'identité. On délègue quand même
        // pour rester cohérent avec l'interface.
        $user = $this->provider->retrieveByCredentials($credentials);

        if ($user === null || !$this->provider->validateCredentials($user, $credentials)) {
            return false;
        }

        $this->login($user);

        return true;
    }

    public function login(AuthenticatableInterface $user, bool $remember = false): void
    {
        $this->user = $user;
        $this->resolved = true;
    }

    public function logout(): void
    {
        // Stateless : rien à détruire côté serveur, sauf si on gère
        // une table de révocation de tokens (à faire ici si besoin).
        $this->user = null;
        $this->resolved = true;
    }

    private function extractToken(): ?string
    {
        $header = $this->request->header($this->headerName);

        if ($header !== null && str_starts_with($header, 'Bearer ')) {
            return substr($header, 7);
        }

        return $this->request->query($this->queryParam);
    }
}