<?php

declare(strict_types=1);

namespace Core\Providers;

use Core\Container\AbstractServiceProvider;
use Core\Services\IndependentServiceManifestValidator;
use Core\Services\Registry\CatalogManager;
use Core\Services\Registry\GitHubPagesRegistryProvider;
use Core\Services\Registry\IndependentServiceManager;
use Core\Services\Registry\IndependentServiceMigrationManager;
use Core\Services\Registry\NativeRegistryHttpClient;
use Core\Services\Registry\NativePackageDownloader;
use Core\Services\Registry\OpenSslPackageSignatureVerifier;
use Core\Services\Registry\PackageDownloaderInterface;
use Core\Services\Registry\PackageSignatureVerifierInterface;
use Core\Services\Registry\RegistryCatalogValidator;
use Core\Services\Registry\RegistryException;
use Core\Services\Registry\RegistryHttpClientInterface;
use Core\Services\Registry\RegistryProviderInterface;
use Core\Services\Registry\ServicePackageInstaller;
use InvalidArgumentException;
use RuntimeException;

final class ServiceRegistryProvider extends AbstractServiceProvider
{
    public function register(): void
    {
        $this->singleton(RegistryCatalogValidator::class, function (): RegistryCatalogValidator {
            $settings = $this->settings();
            return new RegistryCatalogValidator($this->maxBytes($settings));
        });

        $this->singleton(RegistryHttpClientInterface::class, function (): RegistryHttpClientInterface {
            $settings = $this->settings();
            $http = $settings['http'] ?? [];
            if (!is_array($http)) {
                throw new InvalidArgumentException('La configuration HTTP du registre doit être un tableau.');
            }

            return new NativeRegistryHttpClient(
                timeoutSeconds: $this->timeout($http),
                maxResponseBytes: $this->maxBytes($settings),
            );
        });

        $this->singleton(PackageDownloaderInterface::class, function (): PackageDownloaderInterface {
            return new NativePackageDownloader();
        });

        $this->singleton(PackageSignatureVerifierInterface::class, function (): PackageSignatureVerifierInterface {
            $settings = $this->settings();
            $trustedKeys = $settings['trusted_keys'] ?? [];
            $revokedKeyIds = $settings['revoked_key_ids'] ?? [];
            $revokedHashes = $settings['revoked_package_hashes'] ?? [];
            if (
                !is_array($trustedKeys) || !is_array($revokedKeyIds) || !array_is_list($revokedKeyIds)
                || !is_array($revokedHashes) || !array_is_list($revokedHashes)
            ) {
                throw new InvalidArgumentException('La configuration de confiance du registre est invalide.');
            }

            return new OpenSslPackageSignatureVerifier($trustedKeys, $revokedKeyIds, $revokedHashes);
        });

        $this->singleton(RegistryProviderInterface::class, function (): RegistryProviderInterface {
            $settings = $this->settings();
            if (!$this->enabled($settings)) {
                throw new RegistryException('Le registre distant est désactivé dans la configuration.');
            }
            $url = $settings['url'] ?? null;
            if (!is_string($url) || trim($url) === '') {
                throw new InvalidArgumentException('L’URL HTTPS du registre distant n’est pas configurée.');
            }

            return new GitHubPagesRegistryProvider(
                $url,
                $this->get(RegistryHttpClientInterface::class),
            );
        });

        $this->singleton(CatalogManager::class, function (): CatalogManager {
            $settings = $this->settings();
            $provider = $this->enabled($settings)
                ? $this->get(RegistryProviderInterface::class)
                : null;

            return new CatalogManager(
                $provider,
                $this->get(RegistryCatalogValidator::class),
                $this->cacheDirectory($settings),
            );
        });

        $this->singleton(ServicePackageInstaller::class, function (): ServicePackageInstaller {
            $settings = $this->app()->config('independent_services', []);
            if (!is_array($settings)) {
                throw new InvalidArgumentException('La configuration des services indépendants doit être un tableau.');
            }

            return new ServicePackageInstaller(
                $this->resolveServiceDirectory($settings['directory'] ?? 'services'),
                $this->frameworkVersion($settings),
                $this->get(PackageDownloaderInterface::class),
                new IndependentServiceManifestValidator(),
                new \Core\Services\Registry\ZipPackageExtractor(),
                $this->get(PackageSignatureVerifierInterface::class),
            );
        });

        $this->singleton(IndependentServiceManager::class, function (): IndependentServiceManager {
            $settings = $this->app()->config('independent_services', []);
            if (!is_array($settings)) {
                throw new InvalidArgumentException('La configuration des services indépendants doit être un tableau.');
            }
            $statePath = $settings['state_file'] ?? 'storage/framework/services.json';
            if (!is_string($statePath) || trim($statePath) === '') {
                throw new InvalidArgumentException('Le chemin d’activation des services est invalide.');
            }

            return new IndependentServiceManager(
                $this->resolveServiceDirectory($settings['directory'] ?? 'services'),
                $this->resolvePath($statePath),
                $this->frameworkVersion($settings),
                new IndependentServiceManifestValidator(),
                function (string $serviceId): void {
                    $this->get(IndependentServiceMigrationManager::class)
                        ->prepareForEnable($serviceId);
                },
            );
        });

        $this->singleton(IndependentServiceMigrationManager::class, function (): IndependentServiceMigrationManager {

            if ($this->has(\Core\Database\ConnectionManager::class)) {
                $driver = $this->app()->config('db.driver');

                $this->get(\Core\Database\ConnectionManager::class)->setDefault($driver);
            }
            $connectionManager = $this->app()->get(\Core\Database\ConnectionManager::class);
            return new IndependentServiceMigrationManager(
                $this->get(IndependentServiceManager::class),
                $connectionManager->connection(),
                $this->schema($connectionManager->connection()),
            );
        });
    }

    /**
     * @param \Core\Database\Connection $connection
     */
    private function schema(\Core\Database\Connection $connection): \Core\Database\Schema\RawSchemaBuilderInterface
    {
        $driver = $this->app()->config('db.driver', 'mysql');

        return match ($driver) {
            'mysql' => new \Core\Database\Schema\MysqlSchemaBuilder($connection),
            'pgsql' => new \Core\Database\Schema\PostgresSchemaBuilder($connection),
            'sqlite' => new \Core\Database\Schema\SqliteSchemaBuilder($connection),
            default => throw new RuntimeException("Pilote de base de données non supporté : {$driver}"),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function settings(): array
    {
        $settings = $this->app()->config('service.registry', []);
        if (!is_array($settings)) {
            throw new InvalidArgumentException('La configuration du registre doit être un tableau.');
        }

        return $settings;
    }

    /**
     * @param array<string, mixed> $settings
     */
    private function enabled(array $settings): bool
    {
        $value = $settings['enabled'] ?? false;
        if (is_bool($value)) {
            return $value;
        }
        if (is_string($value) || is_int($value)) {
            $parsed = filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);
            if ($parsed !== null) {
                return $parsed;
            }
        }

        throw new InvalidArgumentException('L’option service.registry.enabled doit être booléenne.');
    }

    /**
     * @param array<string, mixed> $settings
     */
    private function maxBytes(array $settings): int
    {
        $http = $settings['http'] ?? [];
        if (!is_array($http)) {
            throw new InvalidArgumentException('La configuration HTTP du registre doit être un tableau.');
        }
        $maxBytes = $http['maxbytes'] ?? 1048576;
        if (is_string($maxBytes) && ctype_digit($maxBytes)) {
            $maxBytes = (int) $maxBytes;
        }
        if (!is_int($maxBytes) || $maxBytes < 1024 || $maxBytes > 10485760) {
            throw new InvalidArgumentException('La taille maximale des documents du registre doit être comprise entre 1 Ko et 10 Mo.');
        }

        return $maxBytes;
    }

    /**
     * @param array<string, mixed> $http
     */
    private function timeout(array $http): int
    {
        $timeout = $http['timeout'] ?? 10;
        if (is_string($timeout) && ctype_digit($timeout)) {
            $timeout = (int) $timeout;
        }
        if (!is_int($timeout) || $timeout < 1 || $timeout > 60) {
            throw new InvalidArgumentException('Le délai HTTP du registre doit être compris entre 1 et 60 secondes.');
        }

        return $timeout;
    }

    /**
     * @param array<string, mixed> $settings
     */
    private function cacheDirectory(array $settings): string
    {
        $cache = $settings['cache'] ?? [];
        if (!is_array($cache)) {
            throw new InvalidArgumentException('La configuration du cache du registre doit être un tableau.');
        }
        $path = $cache['path'] ?? 'storage/cache/service-registry';
        if (!is_string($path) || trim($path) === '' || str_contains($path, "\0")) {
            throw new InvalidArgumentException('Le chemin du cache du registre est invalide.');
        }

        $normalized = str_replace('\\', '/', trim($path));
        if (
            str_starts_with($normalized, '/')
            || preg_match('/^[A-Za-z]:\//', $normalized) === 1
            || in_array('..', explode('/', $normalized), true)
            || strtolower(explode('/', $normalized)[0]) === 'public'
        ) {
            throw new InvalidArgumentException('Le cache du registre doit être un chemin local relatif hors du dossier public.');
        }

        return $this->app()->basePath($path);
    }

    private function resolvePath(mixed $path): string
    {
        if (!is_string($path) || trim($path) === '' || str_contains($path, "\0")) {
            throw new InvalidArgumentException('Un chemin des services indépendants est invalide.');
        }
        $path = trim($path);
        $normalized = str_replace('\\', '/', $path);
        if (in_array('..', explode('/', $normalized), true)) {
            throw new InvalidArgumentException('Les chemins des services indépendants ne peuvent pas remonter dans l’arborescence.');
        }
        $absolute = str_starts_with($path, DIRECTORY_SEPARATOR)
            || preg_match('/^[A-Za-z]:[\\\\\/]/', $path) === 1;

        return $absolute ? $path : $this->app()->basePath($path);
    }

    /**
     * @param array<string, mixed> $settings
     */
    private function frameworkVersion(array $settings): string
    {
        $version = $settings['framework_version'] ?? \Core\Application\Application::VERSION;
        if (
            !is_string($version)
            || preg_match('/^\d+\.\d+\.\d+(?:-[0-9A-Za-z.-]+)?(?:\+[0-9A-Za-z.-]+)?$/', $version) !== 1
        ) {
            throw new InvalidArgumentException('La version du framework configurée pour les services est invalide.');
        }

        return $version;
    }

    private function resolveServiceDirectory(mixed $path): string
    {
        $directory = $this->resolvePath($path);
        $publicDirectory = $this->app()->basePath('public');
        $publicRoot = realpath($publicDirectory) ?: rtrim($publicDirectory, '/\\');
        $realDirectory = realpath($directory) ?: $directory;
        $normalizedPublic = rtrim(str_replace('\\', '/', $publicRoot), '/') . '/';
        $normalizedDirectory = rtrim(str_replace('\\', '/', $realDirectory), '/') . '/';
        if (DIRECTORY_SEPARATOR === '\\') {
            $normalizedPublic = strtolower($normalizedPublic);
            $normalizedDirectory = strtolower($normalizedDirectory);
        }
        if (str_starts_with($normalizedDirectory, $normalizedPublic)) {
            throw new InvalidArgumentException('Le répertoire des services ne peut pas se trouver dans le répertoire public.');
        }

        return $directory;
    }
}
