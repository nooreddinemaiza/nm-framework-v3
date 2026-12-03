<?php

declare(strict_types=1);

namespace Core\Security\Auth;

interface UserRepositoryInterface
{
    public function findById(int|string $id): ?AuthenticatableInterface;

    /**
     * @param array<string, mixed> $criteria Champs d'identification uniquement
     *        (ex: ['email' => ...]), jamais le mot de passe.
     */
    public function findOneByCredentials(array $criteria): ?AuthenticatableInterface;
}