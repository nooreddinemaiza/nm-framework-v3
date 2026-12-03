<?php

declare(strict_types=1);

namespace Core\Config\Defaults;

use Core\Config\Contracts\DefaultVariablesProviderInterface;

/**
 * Combine plusieurs providers (ex : DefaultVariablesProvider + un bloc "Redis")
 * pour composer les valeurs par défaut sans dupliquer de code.
 */
final class CompositeDefaultVariablesProvider implements DefaultVariablesProviderInterface
{
    /** @var DefaultVariablesProviderInterface[] */
    private array $providers;

    public function __construct(DefaultVariablesProviderInterface ...$providers)
    {
        $this->providers = $providers;
    }

    public function defaults(?array $keys = []): array
    {
        $defaults = [];

        foreach ($this->providers as $provider) {
            $defaults = [...$defaults, ...$provider->defaults()];
        }

        return $defaults;
    }
}
