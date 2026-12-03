<?php

declare(strict_types=1);

namespace Core\Services;

use Throwable;

final class IndependentServiceDiscovery
{
    public function __construct(
        private readonly string $directory,
        private readonly string $frameworkVersion,
        private readonly IndependentServiceManifestValidator $validator = new IndependentServiceManifestValidator(),
    ) {
    }

    /**
     * @return array{services: array<string, IndependentServiceDefinition>, errors: list<array{directory: string, message: string}>}
     */
    public function discover(): array
    {
        if (!is_dir($this->directory)) {
            return ['services' => [], 'errors' => []];
        }

        $root = realpath($this->directory);
        if ($root === false || is_link($this->directory)) {
            return [
                'services' => [],
                'errors' => [['directory' => $this->directory, 'message' => 'Le répertoire des services est invalide.']],
            ];
        }

        $directories = glob($root . DIRECTORY_SEPARATOR . '*', GLOB_ONLYDIR) ?: [];
        sort($directories, SORT_STRING);
        $services = [];
        $errors = [];

        foreach ($directories as $directory) {
            if (is_link($directory)) {
                $errors[] = ['directory' => $directory, 'message' => 'Les liens symboliques de service ne sont pas autorisés.'];
                continue;
            }

            try {
                $definition = $this->validator->validate($directory, $this->frameworkVersion);
                if (isset($services[$definition->id])) {
                    throw new \InvalidArgumentException('Identifiant de service dupliqué.');
                }
                $services[$definition->id] = $definition;
            } catch (Throwable $exception) {
                $errors[] = ['directory' => $directory, 'message' => $exception->getMessage()];
            }
        }

        return ['services' => $services, 'errors' => $errors];
    }
}
