<?php

declare(strict_types=1);

namespace Core\Config\Bridge;

use Core\Config\Config;
use Core\Config\Contracts\EnvironmentInterface;
use Core\Config\Contracts\SensitiveKeyDetectorInterface;
use Core\Config\Contracts\EnvKeyConverterInterface;
use Core\Config\Security\DefaultSensitiveKeyDetector;

final class EnvironmentConfigBridge
{
    public function __construct(
        private readonly SensitiveKeyDetectorInterface $detector = new DefaultSensitiveKeyDetector(),
        private readonly EnvKeyConverterInterface $converter = new DotEnvKeyConverter(),
    ) {}

    public function importInto(Config $config, EnvironmentInterface $env): Config
    {
        $overrides = [];

        foreach ($env->all() as $key => $value) {
            if ($this->detector->isSensitive($key)) {
                continue;
            }

            $this->setNested($overrides, $this->converter->toConfigKey($key), $value);
        }

        // merge() écrase les valeurs scalaires existantes -> l'env gagne toujours
        return $config->merge($overrides);
    }

    private function setNested(array &$target, string $dottedKey, mixed $value): void
    {
        $segments = explode('.', $dottedKey);
        $ref = &$target;

        foreach ($segments as $i => $segment) {
            if ($i === array_key_last($segments)) {
                $ref[$segment] = $value;
                break;
            }
            if (!isset($ref[$segment]) || !is_array($ref[$segment])) {
                $ref[$segment] = [];
            }
            $ref = &$ref[$segment];
        }
    }
}