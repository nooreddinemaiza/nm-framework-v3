<?php

declare(strict_types=1);

namespace Core\Security\Auth\Guard;


use Core\Http\Request;
use Core\Http\SessionInterface;
use Core\Security\Auth\AuthenticatableInterface;
use Core\Security\Auth\GuardInterface;
use Core\Security\Auth\UserProviderInterface;

class SessionGuard implements GuardInterface
{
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
        // getUserId() valide désormais aussi, en interne, l'enregistrement
        // de session en base si un store est branché : une session révoquée
        // à distance (page "mes appareils", action admin) redevient donc
        // immédiatement anonyme ici, sans action supplémentaire.
        $id = $this->session->getUserId();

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

    /**
     * CORRIGÉ (bug) : "remember" était auparavant déduit de
     * !empty($user->remember_token), un attribut du modèle qui n'a aucun
     * rapport avec la case "se souvenir de moi" cochée au formulaire de
     * connexion courant — il pouvait rester vrai (ou faux) indépendamment
     * du choix réel de l'utilisateur à CETTE connexion. $remember est
     * maintenant un paramètre explicite, à faire remonter depuis le
     * contrôleur jusqu'ici (voir Authentication::loginPost()).
     */
    public function login(AuthenticatableInterface $user, bool $remember = false): void
    {
        $data = [
            'name' => $user->name ?? '',
            'email' => $user->email ?? '',
            'username' => $user->username ?? '',
            'phone' => $user->phone ?? '',
            'two_factor_enabled' => $user->two_factor_enabled ?? '',
        ];

        $request = Request::fromGlobals();
        $client_ip = $client_ip ?? $request->getClientIp();
        $client_agent = $client_agent ?? $request->header("User-Agent");

        $this->session->login(
            userId: $user->getAuthIdentifier(),
            userData: $data,
            remember: $remember,
            client_ip: $client_ip,
            client_agent: $client_agent,
        );
        $this->user = $user;
        $this->resolved = true;
    }

    public function logout(): void
    {
        $this->session->logout();
        $this->user = null;
        $this->resolved = true;
    }
}