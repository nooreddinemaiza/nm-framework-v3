<?php

declare(strict_types=1);

namespace Core\Security\Auth\Provider;

use App\Models\User;
use App\Models\UserSession;
use Core\Security\Auth\AuthenticatableInterface;
use Core\Security\Auth\UserProviderInterface;
use Core\Security\HasherInterface;

final class DatabaseUserProvider implements UserProviderInterface
{
    public function __construct(
        private readonly HasherInterface $hasher,
    ) {}

    public function retrieveById(int|string $identifier): ?AuthenticatableInterface
    {
        return User::find($identifier);
    }

    public function retrieveByCredentials(array $credentials): ?AuthenticatableInterface
    {
        if (isset($credentials['email'])) {
            return User::findByMail($credentials['email']);
        } elseif (isset($credentials['remember_token'])) {
            return UserSession::findByToken($credentials['remember_token']);
        } else {
            return null;
        }
    }

    public function validateCredentials(AuthenticatableInterface $user, array $credentials): bool
    {
        // Cas email + mot de passe
        if (isset($credentials['password'])) {
            return $this->hasher->verify($credentials['password'], $user->getAuthPassword());
        }

        // Cas token (remember-me) : la simple récupération en base
        // via retrieveByCredentials() suffit à prouver l'identité.
        return isset($credentials['remember_token']);
    }
}
