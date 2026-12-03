<?php

declare(strict_types=1);

namespace Core\Database;

use Closure;
use InvalidArgumentException;

final class ConnectionManager
{
    /** @var array<string, Connection> */
    private array $connections = [];

    /** @var array<string, Closure(): Connection> */
    private array $factories = [];

    public function __construct(private string $default = 'mysql') {}

    /**
     * @param Closure(): Connection $factory
     */
    public function extend(string $name, Closure $factory): void
    {
        $this->factories[$name] = $factory;
        unset($this->connections[$name]);
    }

    public function connection(?string $name = null): Connection
    {
        $name ??= $this->default;

        return $this->connections[$name] ??= $this->resolve($name);
    }

    public function setDefault(string $name): void
    {
        $this->default = $name;
    }

    public function getDefault(): string
    {
        return $this->default;
    }

    private function resolve(string $name): Connection
    {
        if (!isset($this->factories[$name])) {
            throw new InvalidArgumentException("Aucune connexion nommée [{$name}] n'est enregistrée.");
        }

        return ($this->factories[$name])();
    }
}
