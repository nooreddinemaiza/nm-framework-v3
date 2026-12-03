<?php

declare(strict_types=1);

namespace Core\Routing;

use Closure;
use Core\Container\Container;

/**
 * Adaptateur par défaut : délègue l'appel des actions au Container du framework.
 * C'est le seul point du routage qui connaît le Container concret.
 */
final class ContainerActionInvoker implements ActionInvokerInterface
{
    public function __construct(private readonly Container $container)
    {
    }

    public function invoke(Closure|string|array $action, array $parameters): mixed
    {
        return $this->container->call($action, $parameters);
    }
}