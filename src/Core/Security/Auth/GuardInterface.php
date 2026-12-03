<?php

declare(strict_types=1);

namespace Core\Security\Auth;

interface GuardInterface
{
    public function check(): bool;

    public function user(): ?AuthenticatableInterface;

    public function id(): int|string|null;

    /**
     * @param array<string, mixed> $credentials
     */
    public function attempt(array $credentials): bool;

    /**
     * @param bool $remember Transmis tel quel jusqu'à Session::login(), qui
     *   décide de la durée de vie de l'enregistrement de session et de la
     *   pose (ou non) du cookie "remember me".
     */
    public function login(AuthenticatableInterface $user, bool $remember = false): void;

    public function logout(): void;
}