<?php

declare(strict_types=1);

namespace Core\Security\Auth;

use Closure;
use InvalidArgumentException;
use Core\Security\Auth\GuardInterface;

final class AuthManager implements GuardInterface
{
    /** @var array<string, GuardInterface> */
    private array $resolved = [];

    /** @var array<string, Closure(): GuardInterface> */
    private array $factories = [];

    public function __construct(private string $default) {}

    /**
     * @param Closure(): GuardInterface $factory
     */
    public function extend(string $name, Closure $factory): void
    {
        $this->factories[$name] = $factory;
        unset($this->resolved[$name]);
    }

    public function guard(?string $name = null): GuardInterface
    {
        $name ??= $this->default;

        return $this->resolved[$name] ??= $this->createGuard($name);
    }

    public function setDefault(string $name): void
    {
        $this->default = $name;
    }

    public function getDefault(): string
    {
        return $this->default;
    }

    public function check(): bool
    {
        return $this->guard()->check();
    }

    public function user(): ?AuthenticatableInterface
    {
        return $this->guard()->user();
    }

    public function id(): int|string|null
    {
        return $this->guard()->id();
    }

    public function attempt(array $credentials): bool
    {
        return $this->guard()->attempt($credentials);
    }

    public function login(AuthenticatableInterface $user, bool $remember = false): void
    {
        $this->guard()->login($user, $remember);
    }

    public function logout(): void
    {
        $this->guard()->logout();
    }

    private function createGuard(string $name): GuardInterface
    {
        if (!isset($this->factories[$name])) {
            throw new InvalidArgumentException("Aucun guard nommé [{$name}] n'est enregistré.");
        }

        return ($this->factories[$name])();
    }
}