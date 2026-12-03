<?php

declare(strict_types=1);

namespace Core\Services\Registry;

use Core\Services\IndependentServiceDefinition;
use Core\Services\IndependentServiceManifestValidator;
use Throwable;

final class ServicePackageInstaller
{
    private const MAX_PACKAGE_BYTES = 52428800;

    public function __construct(
        private readonly string $servicesDirectory,
        private readonly string $frameworkVersion,
        private readonly PackageDownloaderInterface $downloader = new NativePackageDownloader(),
        private readonly IndependentServiceManifestValidator $manifestValidator = new IndependentServiceManifestValidator(),
        private readonly ZipPackageExtractor $extractor = new ZipPackageExtractor(),
        private readonly PackageSignatureVerifierInterface $signatureVerifier = new OpenSslPackageSignatureVerifier(),
    ) {
    }

    /**
     * Install a validated registry manifest into the local services directory.
     * Installed services remain disabled until explicitly enabled.
     *
     * @param array<string, mixed> $manifest
     */
    public function install(array $manifest): IndependentServiceDefinition
    {
        return $this->installPackage($manifest, false);
    }

    /**
     * @param array<string, mixed> $manifest
     */
    public function upgrade(
        array $manifest,
        IndependentServiceManager $services,
        bool $force = false,
        bool $allowEnabled = false,
    ): IndependentServiceDefinition
    {
        $id = $manifest['id'] ?? null;
        if (!is_string($id)) {
            throw new RegistryException('Le manifeste distant ne contient pas d’identifiant de service valide.');
        }
        $services->assertCanUpgrade($id, $allowEnabled);

        return $this->installPackage($manifest, true, $force, $services);
    }

    /**
     * @param array<string, mixed> $manifest
     */
    private function installPackage(
        array $manifest,
        bool $replaceExisting,
        bool $force = false,
        ?IndependentServiceManager $services = null,
    ): IndependentServiceDefinition
    {
        $id = $manifest['id'] ?? null;
        $version = $manifest['version'] ?? null;
        $package = $manifest['package'] ?? null;
        if (!is_string($id)
            || strlen($id) > 64
            || preg_match('/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/', $id) !== 1
            || !is_string($version)
            || !is_array($package)
            || ($package['type'] ?? null) !== 'zip'
            || !is_string($package['url'] ?? null)
            || !is_string($package['sha256'] ?? null)
            || preg_match('/^[a-f0-9]{64}$/i', $package['sha256']) !== 1) {
            throw new RegistryException('Le manifeste distant ne contient pas les informations de paquet valides.');
        }

        $servicesRoot = $this->ensureServicesDirectory();
        $target = $servicesRoot . DIRECTORY_SEPARATOR . $id;
        $previous = null;
        if (file_exists($target) || is_link($target)) {
            if (!$replaceExisting || is_link($target) || !is_dir($target)) {
                throw new RegistryException("Le service [{$id}] existe déjà; cette opération ne peut pas le remplacer.");
            }
            $previous = $this->manifestValidator->validate($target, $this->frameworkVersion);
            $versionOrder = version_compare($version, $previous->version);
            if ($versionOrder < 0 || ($versionOrder === 0 && !$force)) {
                throw new RegistryException(
                    $versionOrder < 0
                        ? 'Une mise à niveau ne peut pas installer une version antérieure.'
                        : 'La mise à niveau doit installer une version strictement supérieure (ou utiliser --force pour la réinstaller).'
                );
            }
        } elseif ($replaceExisting) {
            throw new RegistryException("Le service [{$id}] n’est pas installé; utilisez plutôt service:install.");
        }
        $workDirectory = $servicesRoot . DIRECTORY_SEPARATOR . '.registry-install-' . bin2hex(random_bytes(12));
        if (!mkdir($workDirectory, 0700)) {
            throw new RegistryException('Impossible de créer le répertoire temporaire d’installation.');
        }

        $failure = null;
        $preserveWorkDirectory = false;
        try {
            $archive = $workDirectory . DIRECTORY_SEPARATOR . 'package.zip';
            $this->downloader->download($package['url'], $archive, self::MAX_PACKAGE_BYTES);
            $archiveSize = filesize($archive);
            if ($archiveSize === false || $archiveSize < 22 || $archiveSize > self::MAX_PACKAGE_BYTES) {
                throw new RegistryException('La taille du paquet téléchargé est invalide.');
            }
            $actualHash = hash_file('sha256', $archive);
            if ($actualHash === false || !hash_equals(strtolower($package['sha256']), strtolower($actualHash))) {
                throw new RegistryException('L’empreinte SHA-256 du paquet ne correspond pas au manifeste du registre.');
            }
            if (!is_string($package['key_id'] ?? null) || !is_string($package['signature'] ?? null)) {
                throw new RegistryException('Le manifeste distant ne contient pas la clé et la signature du paquet.');
            }
            $this->signatureVerifier->verify(
                $id,
                $version,
                strtolower($package['sha256']),
                $package['key_id'],
                $package['signature']
            );

            $extracted = $workDirectory . DIRECTORY_SEPARATOR . 'extracted';
            $this->extractor->extract($archive, $extracted, $id);
            $candidate = $extracted . DIRECTORY_SEPARATOR . $id;
            $definition = $this->manifestValidator->validate($candidate, $this->frameworkVersion);
            if ($definition->id !== $id || $definition->version !== $version) {
                throw new RegistryException('L’identité ou la version du paquet ne correspond pas au manifeste du registre.');
            }
            if ($previous !== null && $services !== null) {
                $services->assertCanReplace($definition);
            }
            if ($previous === null && (file_exists($target) || is_link($target))) {
                throw new RegistryException('Le répertoire du service est apparu pendant l’installation; aucune donnée n’a été remplacée.');
            }
            if ($previous !== null && (is_link($target) || !is_dir($target))) {
                throw new RegistryException('Le service installé a changé pendant la mise à niveau.');
            }
            $backup = $workDirectory . DIRECTORY_SEPARATOR . 'previous';
            if ($previous !== null && !rename($target, $backup)) {
                throw new RegistryException('Impossible de préserver la version installée avant la mise à niveau.');
            }
            if (!$this->moveValidatedPackage($candidate, $target)) {
                if ($previous !== null && !rename($backup, $target)) {
                    $preserveWorkDirectory = true;
                    throw new RegistryException('La mise à niveau a échoué et la version précédente reste dans [' . $backup . '].');
                }
                throw new RegistryException('Impossible de déplacer le service validé dans son répertoire final.');
            }
            $definition = new IndependentServiceDefinition(
                id: $definition->id,
                name: $definition->name,
                version: $definition->version,
                namespace: $definition->namespace,
                provider: $definition->provider,
                rootPath: $target,
                sourcePath: $target . DIRECTORY_SEPARATOR . 'src',
                dependencies: $definition->dependencies,
                components: $definition->components,
                manifest: $definition->manifest,
            );
        } catch (Throwable $exception) {
            $failure = $exception;
        }

        if (!$preserveWorkDirectory) {
            try {
                $this->removeWorkDirectory($workDirectory);
            } catch (Throwable $cleanupException) {
                if ($failure !== null) {
                    throw new RegistryException(
                        'L’installation a échoué et les fichiers temporaires n’ont pas pu être nettoyés.',
                        previous: $failure
                    );
                }
                throw new RegistryException(
                    'Le service a été installé, mais les fichiers temporaires n’ont pas pu être nettoyés.',
                    previous: $cleanupException
                );
            }
        }

        if ($failure !== null) {
            throw $failure;
        }

        return $definition;
    }

    private function ensureServicesDirectory(): string
    {
        if (is_link($this->servicesDirectory)) {
            throw new RegistryException('Le répertoire des services ne peut pas être un lien symbolique.');
        }
        if (!is_dir($this->servicesDirectory)
            && !mkdir($this->servicesDirectory, 0750, true)
            && !is_dir($this->servicesDirectory)) {
            throw new RegistryException('Impossible de créer le répertoire des services.');
        }
        $root = realpath($this->servicesDirectory);
        if ($root === false || !is_dir($root) || !is_writable($root)) {
            throw new RegistryException('Le répertoire des services est inaccessible en écriture.');
        }

        return $root;
    }

    private function removeWorkDirectory(string $directory): void
    {
        if (!is_dir($directory) || is_link($directory)) {
            throw new RegistryException('Le répertoire temporaire d’installation a disparu ou est invalide.');
        }
        $root = realpath($directory);
        if ($root === false || basename($root) !== basename($directory)) {
            throw new RegistryException('Le répertoire temporaire d’installation a changé pendant le nettoyage.');
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $entry) {
            if ($entry->isLink()) {
                throw new RegistryException('Un lien symbolique inattendu a été trouvé dans les fichiers temporaires.');
            }
            $removed = $entry->isDir()
                ? rmdir($entry->getPathname())
                : unlink($entry->getPathname());
            if (!$removed) {
                throw new RegistryException('Impossible de supprimer un fichier temporaire d’installation.');
            }
        }
        if (!rmdir($root)) {
            throw new RegistryException('Impossible de supprimer le répertoire temporaire d’installation.');
        }
    }

    private function moveValidatedPackage(string $source, string $target): bool
    {
        $attempts = PHP_OS_FAMILY === 'Windows' ? 4 : 1;
        for ($attempt = 0; $attempt < $attempts; ++$attempt) {
            if (@rename($source, $target)) {
                return true;
            }
            if ($attempt + 1 < $attempts) {
                clearstatcache(true, $source);
                clearstatcache(true, $target);
                usleep(50000 * ($attempt + 1));
            }
        }

        return false;
    }
}
