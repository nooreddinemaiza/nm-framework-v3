<?php

declare(strict_types=1);

namespace Core\Logging;

use Closure;
use InvalidArgumentException;
use Stringable;

final class LogManager extends AbstractLogger
{
    /** @var array<string, LoggerInterface> canaux déjà résolus, mis en cache */
    private array $resolved = [];

    /** @var array<string, Closure(): LoggerInterface> */
    private array $factories = [];

    public function __construct(private string $default)
    {
    }

    /**
     * @param Closure(): LoggerInterface $factory
     */
    public function extend(string $name, Closure $factory): void
    {
        $this->factories[$name] = $factory;
        unset($this->resolved[$name]);
    }

    public function channel(?string $name = null): LoggerInterface
    {
        $name ??= $this->default;

        return $this->resolved[$name] ??= $this->createChannel($name);
    }

    public function setDefault(string $name): void
    {
        $this->default = $name;
    }

    public function getDefault(): string
    {
        return $this->default;
    }

    public function log(LogLevel|string $level, string|Stringable $message, array $context = []): void
    {
        $this->channel()->log($level, $message, $context);
    }

    private function createChannel(string $name): LoggerInterface
    {
        if (!isset($this->factories[$name])) {
            throw new InvalidArgumentException("Aucun canal de log nommé [{$name}] n'est enregistré.");
        }

        return ($this->factories[$name])();
    }
}