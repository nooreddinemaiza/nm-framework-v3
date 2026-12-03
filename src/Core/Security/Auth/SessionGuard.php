<?php

declare(strict_types=1);

namespace Core\Security\Auth;

use Core\Http\SessionInterface;
use Core\Security\Auth\GuardInterface;

final class SessionGuard implements GuardInterface
{
    private const SESSION_KEY = '_auth_user_id';

    private ?AuthenticatableInterface $user = null;

    private bool $resolved = false;

    public function __construct(
        private readonly SessionInterface $session,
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
        $id              = $this->session->get(self::SESSION_KEY);

        return $this->user = $id !== null ? $this->provider->retrieveById($id) : null;
    }

    public function id(): int|string|null
    {
        return $this->user()?->getAuthIdentifier();
    }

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
        $this->session->set(self::SESSION_KEY, $user->getAuthIdentifier());
        $this->session->regenerate(); // Protection contre la fixation de session.

        $this->user     = $user;
        $this->resolved = true;
    }

    public function logout(): void
    {
        $this->session->delete(self::SESSION_KEY);
        $this->session->regenerate();

        $this->user     = null;
        $this->resolved = true;
    }
}