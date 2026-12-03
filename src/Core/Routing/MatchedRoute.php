<?php

declare(strict_types=1);

namespace Core\Routing;

final class MatchedRoute
{
    /**
     * @param array<string, string> $parameters
     */
    public function __construct(
        public readonly Route $route,
        public readonly array $parameters,
    ) {
    }
}