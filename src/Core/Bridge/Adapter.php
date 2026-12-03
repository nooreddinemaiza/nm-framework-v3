<?php

declare(strict_types=1);

namespace Core\Bridge;

use Core\Container\Container;

abstract class Adapter implements AdapterInterface
{
    public function __construct(protected readonly Container $container)
    {
    }

    abstract public function isAvailable(): bool;

    abstract public function register(): void;
}
