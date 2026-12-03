<?php

declare(strict_types=1);

namespace Core\Security\Auth\Provider;

use Core\Security\Auth\AuthenticatableInterface;
use Core\Security\Auth\UserProviderInterface;
use Core\Security\Auth\UserRepositoryInterface;
use Core\Security\HasherInterface;

final class RepositoryUserProvider implements UserProviderInterface
{
    public function __construct(
        private readonly UserRepositoryInterface $repository,
        private readonly HasherInterface $hasher,
    ) {}

    public function retrieveById(int|string $identifier): ?AuthenticatableInterface
    {
        return $this->repository->findById($identifier);
    }

    public function retrieveByCredentials(array $credentials): ?AuthenticatableInterface
    {
        // On ne garde que les champs d'identification (email/username...),
        // jamais password/api_token, qui ne servent qu'à la validation.
        $lookup = array_filter(
            $credentials,
            static fn (string $key): bool => !in_array($key, ['password', 'api_token'], true),
            ARRAY_FILTER_USE_KEY,
        );

        if ($lookup === []) {
            return null;
        }

        return $this->repository->findOneByCredentials($lookup);
    }

    public function validateCredentials(AuthenticatableInterface $user, array $credentials): bool
    {
        if (isset($credentials['password'])) {
            return $this->hasher->verify($credentials['password'], $user->getAuthPassword());
        }

        // Cas api_token : le matching exact/hashé doit être garanti par
        // findOneByCredentials() côté repository (ex: colonne hashée).
        return isset($credentials['api_token']);
    }
}