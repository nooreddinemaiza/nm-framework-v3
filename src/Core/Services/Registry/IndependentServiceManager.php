<?php

declare(strict_types=1);

namespace Core\Services\Registry;

use Core\Services\IndependentServiceDefinition;
use Core\Services\IndependentServiceDependencyResolver;
use Core\Services\IndependentServiceManifestValidator;
use Core\Support\Json;
use Core\Support\JsonException;

final class IndependentServiceManager
{
    public function __construct(
        private readonly string $servicesDirectory,
        private readonly string $stateFile,
        private readonly string $frameworkVersion,
        private readonly IndependentServiceManifestValidator $manifestValidator = new IndependentServiceManifestValidator(),
        private readonly ?\Closure $prepareForEnable = null,
    ) {
        if (trim($stateFile) === '' || str_contains($stateFile, "\0")) {
            throw new \InvalidArgumentException('Le chemin d’activation des services est invalide.');
        }
    }

    /**
     * @return list<IndependentServiceDefinition>
     */
    public function installed(): array
    {
        $discovery = (new \Core\Services\IndependentServiceDiscovery(
            $this->servicesDirectory,
            $this->frameworkVersion,
            $this->manifestValidator
        ))->discover();
        if ($discovery['errors'] !== []) {
            $first = $discovery['errors'][0];
            throw new RegistryException(
                'La découverte des services locaux a échoué dans [' . $first['directory'] . ']: ' . $first['message']
            );
        }

        return array_values($discovery['services']);
    }

    public function enable(string $id): void
    {
        $service = $this->validatedService($id);
        $enabled = $this->readEnabledIds();
        $wasEnabled = in_array($id, $enabled, true);
        if (!in_array($id, $enabled, true)) {
            $enabled[] = $id;
            sort($enabled, SORT_STRING);
        }
        $services = [];
        foreach ($this->installed() as $installed) {
            $services[$installed->id] = $installed;
        }
        $resolution = (new IndependentServiceDependencyResolver())->resolve($services, $enabled);
        if (isset($resolution['errors'][$id])) {
            throw new RegistryException("Le service [{$id}] ne peut pas être activé : {$resolution['errors'][$id]}");
        }
        if ($service->components['migrations'] || $service->components['seeders']) {
            if ($this->prepareForEnable === null) {
                throw new RegistryException(
                    "Impossible de préparer le service [{$id}] avant son activation. "
                    . "Configurez la vérification des migrations et l’exécution des seeders, puis exécutez "
                    . "`php bin/console service:migrate {$id}`."
                );
            }
            ($this->prepareForEnable)($id);
        }
        if (!$wasEnabled) {
            $this->writeEnabledIds($enabled);
        }
    }

    public function disable(string $id): void
    {
        $this->assertCanDisable($id);
        $enabled = $this->readEnabledIds();
        $enabled = array_values(array_filter(
            $enabled,
            static fn(string $enabledId): bool => $enabledId !== $id
        ));
        $this->writeEnabledIds($enabled);
    }

    public function assertCanDisable(string $id): void
    {
        $this->validatedService($id);
        $enabled = $this->readEnabledIds();
        foreach ($this->installed() as $installed) {
            if (in_array($installed->id, $enabled, true)
                && in_array($id, $installed->dependencies, true)) {
                throw new RegistryException(
                    "Le service [{$id}] est requis par le service activé [{$installed->id}]; désactivez d’abord ce dernier."
                );
            }
        }
    }

    public function remove(string $id, bool $force = false): void
    {
        $this->validatedService($id);
        $enabled = $this->readEnabledIds();
        $wasEnabled = in_array($id, $enabled, true);
        if ($wasEnabled && !$force) {
            throw new RegistryException('Désactivez le service avant de le supprimer.');
        }

        foreach ($this->installed() as $installed) {
            if ($installed->id !== $id && in_array($id, $installed->dependencies, true)) {
                throw new RegistryException(
                    "Le service [{$id}] est requis par le service installé [{$installed->id}]; supprimez d’abord ce dernier."
                );
            }
        }

        $root = realpath($this->servicesDirectory);
        $target = $this->servicesDirectory . DIRECTORY_SEPARATOR . $id;
        $realTarget = realpath($target);
        if ($root === false
            || $realTarget === false
            || is_link($target)
            || basename($realTarget) !== $id
            || !str_starts_with($realTarget . DIRECTORY_SEPARATOR, rtrim($root, '/\\') . DIRECTORY_SEPARATOR)) {
            throw new RegistryException('Le chemin du service à supprimer est invalide.');
        }

        $quarantine = $root . DIRECTORY_SEPARATOR . '.registry-remove-' . $id . '-' . bin2hex(random_bytes(8));
        if ($wasEnabled) {
            $this->writeEnabledIds(array_values(array_filter(
                $enabled,
                static fn(string $enabledId): bool => $enabledId !== $id
            )));
        }
        if (!rename($realTarget, $quarantine)) {
            if ($wasEnabled) {
                $this->writeEnabledIds($enabled);
            }
            throw new RegistryException('Impossible de déplacer le service avant sa suppression.');
        }
        $this->removeQuarantinedDirectory($quarantine);
    }

    public function assertCanUpgrade(string $id, bool $allowEnabled = false): void
    {
        $this->assertCanModify($id, $allowEnabled);
    }

    public function assertCanReplace(IndependentServiceDefinition $replacement): void
    {
        $enabled = $this->readEnabledIds();
        if (!in_array($replacement->id, $enabled, true)) {
            return;
        }

        $services = [];
        foreach ($this->installed() as $service) {
            $services[$service->id] = $service;
        }
        $services[$replacement->id] = $replacement;
        $resolution = (new IndependentServiceDependencyResolver())->resolve($services, $enabled);
        if (isset($resolution['errors'][$replacement->id])) {
            throw new RegistryException(
                "Le service [{$replacement->id}] ne peut pas être remplacé : "
                . $resolution['errors'][$replacement->id]
            );
        }
    }

    public function assertCanModify(string $id, bool $allowEnabled = false): void
    {
        $this->validatedService($id);
        if ($allowEnabled) {
            return;
        }
        $enabled = $this->readEnabledIds();
        if (in_array($id, $enabled, true)) {
            throw new RegistryException('Désactivez le service avant cette opération.');
        }
        foreach ($this->installed() as $installed) {
            if (in_array($installed->id, $enabled, true)
                && in_array($id, $installed->dependencies, true)) {
                throw new RegistryException(
                    "Le service [{$id}] est requis par le service activé [{$installed->id}]; désactivez d’abord ce dernier."
                );
            }
        }
    }

    /**
     * @return list<string>
     */
    public function enabledIds(): array
    {
        return $this->readEnabledIds();
    }

    /**
     * @return list<string>
     */
    public function enabledInstalledIds(): array
    {
        $enabled = array_fill_keys($this->readEnabledIds(), true);
        $installed = [];
        foreach ($this->installed() as $service) {
            if (isset($enabled[$service->id])) {
                $installed[] = $service->id;
            }
        }

        return $installed;
    }

    public function isEnabled(string $id): bool
    {
        return in_array($id, $this->enabledInstalledIds(), true);
    }

    /**
     * Clear activation state before reinstalling the host application.
     *
     * @return list<string> Removed service IDs.
     */
    public function resetForInstallation(bool $removeFiles): array
    {
        $this->writeEnabledIds([]);
        if (!$removeFiles) {
            return [];
        }

        $remaining = [];
        foreach ($this->installed() as $service) {
            $remaining[$service->id] = $service;
        }

        $removalOrder = [];
        while ($remaining !== []) {
            $leaf = null;
            foreach ($remaining as $id => $_service) {
                $hasDependent = false;
                foreach ($remaining as $candidateId => $candidate) {
                    if ($candidateId !== $id && in_array($id, $candidate->dependencies, true)) {
                        $hasDependent = true;
                        break;
                    }
                }
                if (!$hasDependent) {
                    $leaf = $id;
                    break;
                }
            }

            if ($leaf === null) {
                throw new RegistryException('Les dépendances circulaires empêchent la suppression des services.');
            }
            $removalOrder[] = $leaf;
            unset($remaining[$leaf]);
        }

        foreach ($removalOrder as $id) {
            $this->remove($id);
        }

        return $removalOrder;
    }

    private function validatedService(string $id): IndependentServiceDefinition
    {
        if (strlen($id) > 64 || preg_match('/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/', $id) !== 1) {
            throw new RegistryException('L’identifiant du service est invalide.');
        }
        $root = realpath($this->servicesDirectory);
        $path = $this->servicesDirectory . DIRECTORY_SEPARATOR . $id;
        if ($root === false || is_link($this->servicesDirectory) || is_link($path)) {
            throw new RegistryException('Le service demandé est absent ou invalide.');
        }
        $serviceRoot = realpath($path);
        if ($serviceRoot === false
            || basename($serviceRoot) !== $id
            || !str_starts_with($serviceRoot . DIRECTORY_SEPARATOR, rtrim($root, '/\\') . DIRECTORY_SEPARATOR)) {
            throw new RegistryException('Le service demandé est absent ou sort du répertoire des services.');
        }

        try {
            return $this->manifestValidator->validate($serviceRoot, $this->frameworkVersion);
        } catch (\Throwable $exception) {
            throw new RegistryException("Le service [{$id}] n’est pas valide : {$exception->getMessage()}", previous: $exception);
        }
    }

    /**
     * @return list<string>
     */
    private function readEnabledIds(): array
    {
        $path = $this->statePath();
        if (!file_exists(dirname($path)) && !is_link(dirname($path))) {
            return [];
        }
        $directory = $this->stateDirectory();
        if (!file_exists($path)) {
            return [];
        }
        if (is_link($path) || !is_file($path) || !is_readable($path)) {
            throw new RegistryException('Le fichier d’activation des services est illisible ou invalide.');
        }

        try {
            $state = Json::fromFile($path, $directory, maxBytes: 65536);
        } catch (JsonException $exception) {
            throw new RegistryException('Impossible de lire l’état local des services.', previous: $exception);
        }
        $enabled = is_array($state) ? ($state['enabled'] ?? null) : null;
        if (!is_array($enabled) || !array_is_list($enabled)) {
            throw new RegistryException('L’état local des services doit contenir une liste « enabled ».');
        }
        foreach ($enabled as $enabledId) {
            if (!is_string($enabledId)
                || preg_match('/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/', $enabledId) !== 1) {
                throw new RegistryException('L’état local contient un identifiant de service invalide.');
            }
        }

        return array_values(array_unique($enabled));
    }

    /**
     * @param list<string> $enabled
     */
    private function writeEnabledIds(array $enabled): void
    {
        $directory = $this->ensureStateDirectory();
        $path = $directory . DIRECTORY_SEPARATOR . basename($this->stateFile);
        if (is_link($path)) {
            throw new RegistryException('Le fichier d’activation des services ne peut pas être un lien symbolique.');
        }
        try {
            Json::toFile($path, ['enabled' => $enabled], $directory);
        } catch (JsonException $exception) {
            throw new RegistryException('Impossible d’enregistrer l’état local des services.', previous: $exception);
        }
    }

    private function statePath(): string
    {
        return $this->stateFile;
    }

    private function stateDirectory(): string
    {
        $directory = dirname($this->stateFile);
        if (is_link($directory)) {
            throw new RegistryException('Le répertoire de l’état des services ne peut pas être un lien symbolique.');
        }
        $realDirectory = realpath($directory);
        if ($realDirectory === false || !is_dir($realDirectory) || is_link($directory)) {
            throw new RegistryException('Le répertoire de l’état des services est absent ou invalide.');
        }

        return $realDirectory;
    }

    private function ensureStateDirectory(): string
    {
        $directory = dirname($this->stateFile);
        if (is_link($directory)) {
            throw new RegistryException('Le répertoire de l’état des services ne peut pas être un lien symbolique.');
        }
        if (!is_dir($directory)
            && !mkdir($directory, 0750, true)
            && !is_dir($directory)) {
            throw new RegistryException('Impossible de créer le répertoire de l’état des services.');
        }
        $realDirectory = realpath($directory);
        if ($realDirectory === false || !is_dir($realDirectory) || !is_writable($realDirectory)) {
            throw new RegistryException('Le répertoire de l’état des services est inaccessible en écriture.');
        }

        return $realDirectory;
    }

    private function removeQuarantinedDirectory(string $directory): void
    {
        if (!is_dir($directory) || is_link($directory)) {
            throw new RegistryException('Le répertoire mis en quarantaine est absent ou invalide.');
        }
        $root = realpath($directory);
        if ($root === false || basename($root) !== basename($directory)) {
            throw new RegistryException('Le répertoire mis en quarantaine a changé pendant la suppression.');
        }
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $entry) {
            if ($entry->isLink()) {
                throw new RegistryException('Un lien symbolique inattendu empêche la suppression du service.');
            }
            $removed = $entry->isDir()
                ? rmdir($entry->getPathname())
                : unlink($entry->getPathname());
            if (!$removed) {
                throw new RegistryException("Impossible de supprimer un fichier du service; les fichiers restants sont sous [{$root}].");
            }
        }
        if (!rmdir($root)) {
            throw new RegistryException("Impossible de terminer la suppression du service; les fichiers restants sont sous [{$root}].");
        }
    }
}
