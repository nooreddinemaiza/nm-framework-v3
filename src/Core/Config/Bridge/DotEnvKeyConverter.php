<?php

declare(strict_types=1);

namespace Core\Config\Bridge;

use Core\Config\Contracts\EnvKeyConverterInterface;

final class DotEnvKeyConverter implements EnvKeyConverterInterface
{
    public function toConfigKey(string $envKey): string
    {
        return strtolower(str_replace('_', '.', $envKey));
    }

    public function toEnvKey(string $configKey): string
    {
        return strtoupper(str_replace('.', '_', $configKey));
    }
}
