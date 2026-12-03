<?php

declare(strict_types=1);

namespace Core\Services;

use InvalidArgumentException;
use RuntimeException;

final class IndependentServiceManifestValidator
{
    private const COMPONENTS = ['routes', 'migrations', 'seeders', 'views', 'config', 'resources'];

    public function validate(string $serviceDirectory, string $frameworkVersion): IndependentServiceDefinition
    {
        $rootPath = realpath($serviceDirectory);
        if ($rootPath === false || !is_dir($rootPath) || is_link($serviceDirectory)) {
            throw new InvalidArgumentException('Le répertoire du service est absent ou invalide.');
        }

        $manifestPath = $rootPath . DIRECTORY_SEPARATOR . 'service.json';
        if (!is_file($manifestPath) || is_link($manifestPath) || !is_readable($manifestPath)) {
            throw new InvalidArgumentException('Le manifeste service.json est absent ou illisible.');
        }
        $manifestSize = filesize($manifestPath);
        if ($manifestSize === false || $manifestSize > 262144) {
            throw new InvalidArgumentException('Le manifeste dépasse la taille maximale autorisée.');
        }

        try {
            $manifest = json_decode(
                (string) file_get_contents($manifestPath),
                true,
                64,
                JSON_THROW_ON_ERROR
            );
        } catch (\JsonException $exception) {
            throw new InvalidArgumentException('Le manifeste service.json contient un JSON invalide.', previous: $exception);
        }

        if (!is_array($manifest) || array_is_list($manifest)) {
            throw new InvalidArgumentException('Le manifeste doit être un objet JSON.');
        }
        if (($manifest['package_format'] ?? null) !== 1) {
            throw new InvalidArgumentException('La version du format de paquet est absente ou non prise en charge.');
        }

        $id = $this->requiredString($manifest, 'id');
        if (strlen($id) > 64 || !preg_match('/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/', $id)) {
            throw new InvalidArgumentException('L’identifiant du service est invalide.');
        }
        if (basename($rootPath) !== $id) {
            throw new InvalidArgumentException('Le nom du répertoire doit correspondre à l’identifiant du manifeste.');
        }

        $name = $this->requiredString($manifest, 'name');
        $this->requiredString($manifest, 'description');
        $this->requiredString($manifest, 'author');
        $version = $this->requiredString($manifest, 'version');
        if (!$this->isSemanticVersion($version)) {
            throw new InvalidArgumentException('La version du service doit respecter le format x.y.z.');
        }

        $namespace = $this->requiredString($manifest, 'namespace');
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*(?:\\\\[A-Za-z_][A-Za-z0-9_]*)+$/', $namespace)) {
            throw new InvalidArgumentException('Le namespace du service est invalide.');
        }
        $namespaceRoot = strtolower(strtok($namespace, '\\'));
        if (in_array($namespaceRoot, ['app', 'core'], true)) {
            throw new InvalidArgumentException('Le service ne peut pas déclarer un namespace réservé du framework.');
        }

        $provider = $this->requiredString($manifest, 'provider');
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*(?:\\\\[A-Za-z_][A-Za-z0-9_]*)+$/', $provider)
            || !str_starts_with($provider, $namespace . '\\')) {
            throw new InvalidArgumentException('Le provider doit appartenir au namespace déclaré du service.');
        }

        $sourcePath = $rootPath . DIRECTORY_SEPARATOR . 'src';
        $realSourcePath = realpath($sourcePath);
        if ($realSourcePath === false || !is_dir($realSourcePath) || is_link($sourcePath)) {
            throw new InvalidArgumentException('Le répertoire src du service est absent ou invalide.');
        }
        $this->assertWithin($rootPath, $realSourcePath, 'Le répertoire src sort du répertoire du service.');
        $this->assertNoSymbolicLinks($rootPath);

        $providerFile = $realSourcePath
            . DIRECTORY_SEPARATOR
            . str_replace('\\', DIRECTORY_SEPARATOR, substr($provider, strlen($namespace) + 1))
            . '.php';
        if (!is_file($providerFile) || is_link($providerFile) || !is_readable($providerFile)) {
            throw new InvalidArgumentException('Le fichier du provider principal est absent ou illisible.');
        }
        $this->assertWithin($realSourcePath, realpath($providerFile) ?: '', 'Le fichier du provider sort de src.');

        $dependencies = $this->validateDependencies($manifest['dependencies'] ?? null, $id);
        $components = $this->validateComponents($manifest['components'] ?? null, $rootPath);

        $php = $manifest['php'] ?? null;
        if (!is_array($php) || !isset($php['min']) || !is_string($php['min'])) {
            throw new InvalidArgumentException('La compatibilité PHP doit déclarer php.min.');
        }
        if (!$this->isVersionConstraint($php['min'])
            || (array_key_exists('max', $php) && $php['max'] !== null
                && (!is_string($php['max']) || !$this->isVersionConstraint($php['max'])))) {
            throw new InvalidArgumentException('Les contraintes de version PHP sont invalides.');
        }
        if (version_compare(PHP_VERSION, $php['min'], '<')
            || (isset($php['max']) && version_compare(PHP_VERSION, $php['max'], '>'))) {
            throw new RuntimeException('La version de PHP ne satisfait pas les contraintes du service.');
        }

        $framework = $manifest['framework'] ?? null;
        if (!is_array($framework)
            || !isset($framework['min_version'])
            || !is_string($framework['min_version'])
            || !$this->isSemanticVersion($framework['min_version'])) {
            throw new InvalidArgumentException('La compatibilité du framework doit déclarer framework.min_version.');
        }
        if (array_key_exists('max_version', $framework)
            && $framework['max_version'] !== null
            && (!is_string($framework['max_version']) || !$this->isSemanticVersion($framework['max_version']))) {
            throw new InvalidArgumentException('La contrainte framework.max_version est invalide.');
        }
        if (version_compare($frameworkVersion, $framework['min_version'], '<')
            || (isset($framework['max_version'])
                && version_compare($frameworkVersion, $framework['max_version'], '>'))) {
            throw new RuntimeException('La version du framework ne satisfait pas les contraintes du service.');
        }

        $extensions = $manifest['extensions'] ?? null;
        if (!is_array($extensions) || !array_is_list($extensions)) {
            throw new InvalidArgumentException('Les extensions PHP doivent être déclarées dans une liste.');
        }
        foreach ($extensions as $extension) {
            if (!is_string($extension) || $extension === '') {
                throw new InvalidArgumentException('Une extension PHP déclarée est invalide.');
            }
            if (!extension_loaded($extension)) {
                throw new RuntimeException("L’extension PHP requise [{$extension}] n’est pas chargée.");
            }
        }

        return new IndependentServiceDefinition(
            id: $id,
            name: $name,
            version: $version,
            namespace: $namespace,
            provider: $provider,
            rootPath: $rootPath,
            sourcePath: $realSourcePath,
            dependencies: $dependencies,
            components: $components,
            manifest: $manifest,
        );
    }

    private function requiredString(array $manifest, string $key): string
    {
        $value = $manifest[$key] ?? null;
        if (!is_string($value) || trim($value) === '') {
            throw new InvalidArgumentException("Le champ [{$key}] du manifeste est obligatoire.");
        }

        return trim($value);
    }

    private function isSemanticVersion(string $version): bool
    {
        return preg_match('/^\d+\.\d+\.\d+(?:-[0-9A-Za-z.-]+)?(?:\+[0-9A-Za-z.-]+)?$/', $version) === 1;
    }

    private function isVersionConstraint(string $version): bool
    {
        return preg_match('/^\d+(?:\.\d+){1,2}(?:-[0-9A-Za-z.-]+)?$/', $version) === 1;
    }

    /**
     * @return list<string>
     */
    private function validateDependencies(mixed $dependencies, string $serviceId): array
    {
        if (!is_array($dependencies) || !array_is_list($dependencies)) {
            throw new InvalidArgumentException('Les dépendances doivent être déclarées dans une liste.');
        }

        $result = [];
        foreach ($dependencies as $dependency) {
            if (!is_string($dependency)
                || !preg_match('/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/', $dependency)
                || $dependency === $serviceId
                || in_array($dependency, $result, true)) {
                throw new InvalidArgumentException('Une dépendance du service est invalide.');
            }
            $result[] = $dependency;
        }

        return $result;
    }

    /**
     * @return array<string, bool>
     */
    private function validateComponents(mixed $components, string $rootPath): array
    {
        if (!is_array($components) || array_is_list($components)) {
            throw new InvalidArgumentException('Les composants doivent être déclarés dans un objet.');
        }

        $validated = [];
        foreach (self::COMPONENTS as $component) {
            if ($component === 'seeders' && !array_key_exists($component, $components)) {
                $validated[$component] = false;
                continue;
            }
            if (!array_key_exists($component, $components) || !is_bool($components[$component])) {
                throw new InvalidArgumentException("Le composant [{$component}] doit être déclaré par true ou false.");
            }
            $validated[$component] = $components[$component];
        }

        $paths = [
            'routes' => ['Routes' . DIRECTORY_SEPARATOR . 'web.php', 'file'],
            'migrations' => ['Database' . DIRECTORY_SEPARATOR . 'Migrations', 'directory'],
            'seeders' => ['Database' . DIRECTORY_SEPARATOR . 'Seeders', 'directory'],
            'views' => ['Views', 'directory'],
            'config' => ['Config' . DIRECTORY_SEPARATOR . 'config.php', 'file'],
            'resources' => ['Resources', 'directory'],
        ];
        foreach ($paths as $component => [$relative, $type]) {
            if (!$validated[$component]) {
                continue;
            }

            $path = $rootPath . DIRECTORY_SEPARATOR . $relative;
            $exists = $type === 'file' ? is_file($path) : is_dir($path);
            if (!$exists || is_link($path)) {
                throw new InvalidArgumentException("Le composant [{$component}] est déclaré, mais son chemin est absent ou invalide.");
            }
            $this->assertWithin($rootPath, realpath($path) ?: '', "Le chemin [{$component}] sort du répertoire du service.");
        }

        return $validated;
    }

    private function assertWithin(string $root, string $path, string $message): void
    {
        $root = rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        if ($path === '' || !str_starts_with($path . DIRECTORY_SEPARATOR, $root)) {
            throw new InvalidArgumentException($message);
        }
    }

    private function assertNoSymbolicLinks(string $rootPath): void
    {
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($rootPath, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($iterator as $entry) {
            if ($entry->isLink()) {
                throw new InvalidArgumentException('Les liens symboliques ne sont pas autorisés dans un service indépendant.');
            }
        }
    }
}
