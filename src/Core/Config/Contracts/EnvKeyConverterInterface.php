<?php

declare(strict_types=1);


namespace Core\Config\Contracts;

interface EnvKeyConverterInterface
{
    public function toConfigKey(string $envKey): string;
    public function toEnvKey(string $configKey): string;
}