<?php

declare(strict_types=1);

namespace Core\Security\Auth\Provider;

use Core\Security\Auth\AuthenticatableInterface;
use Core\Security\Auth\UserProviderInterface;
use Core\Security\Hasher;

final class InMemoryUserProvider implements UserProviderInterface
{
    /** @var array<int|string, AuthenticatableInterface> */
    private array $users = [];

    public function __construct(private readonly Hasher $hasher) {}

    public function addUser(AuthenticatableInterface $user): void
    {
        $this->users[$user->getAuthIdentifier()] = $user;
    }

    public function retrieveById(int|string $identifier): ?AuthenticatableInterface
    {
        return $this->users[$identifier] ?? null;
    }

    public function retrieveByCredentials(array $credentials): ?AuthenticatableInterface
    {
        if (!isset($credentials['email'])) {
            return null;
        }

        foreach ($this->users as $user) {
            if (method_exists($user, 'getEmail') && $user->getEmail() === $credentials['email']) {
                return $user;
            }
        }

        return null;
    }

    public function validateCredentials(AuthenticatableInterface $user, array $credentials): bool
    {
        if (!isset($credentials['password'])) {
            return false;
        }

        return $this->hasher->verify($credentials['password'], $user->getAuthPassword());
    }
}
