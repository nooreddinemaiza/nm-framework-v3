<?php

declare(strict_types=1);

namespace Core\Services\Registry;

use Core\Support\Json;
use Core\Support\JsonException;

final class CatalogManager
{
    private const CATALOG_FILE = 'catalog.json';
    private const METADATA_FILE = 'metadata.json';
    private const MAX_CACHE_BYTES = 10485760;

    public function __construct(
        private readonly ?RegistryProviderInterface $provider,
        private readonly RegistryCatalogValidator $validator,
        private readonly string $cacheDirectory = 'storage/cache/service-registry',
    ) {
    }

    /**
     * @return array{index: array{catalog_version: int, updated_at: string, services: list<array{id: string, manifest: string}>}, manifests: array<string, array<string, mixed>>}|null
     */
    public function current(): ?array
    {
        return $this->readCatalogEnvelope()['snapshot'] ?? null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function metadata(): ?array
    {
        return $this->readMetadata();
    }

    /**
     * Fetches and validates the whole registry snapshot before replacing the
     * local cache. Network and validation failures leave the previous snapshot untouched.
     *
     * @return array{index: array{catalog_version: int, updated_at: string, services: list<array{id: string, manifest: string}>}, manifests: array<string, array<string, mixed>>}
     */
    public function synchronize(): array
    {
        if ($this->provider === null) {
            throw new RegistryException('Aucun registre distant n’est configuré; le catalogue local reste consultable.');
        }

        $metadata = $this->readMetadata() ?? [];
        $etag = $metadata['etag'] ?? null;
        if ($etag !== null) {
            $this->assertValidEtag($etag);
        }

        $indexResponse = $this->provider->fetchIndex($etag);
        $now = gmdate('Y-m-d\TH:i:s\Z');
        if ($indexResponse->status === 304) {
            $envelope = $this->readCatalogEnvelope();
            if ($envelope === null) {
                throw new RegistryException('Le registre a répondu 304, mais aucun catalogue local valide n’existe.');
            }
            $current = $envelope['snapshot'];
            $responseEtag = $indexResponse->header('etag');
            if ($responseEtag !== null) {
                $this->assertValidEtag($responseEtag);
            }
            $newMetadata = array_replace($metadata, [
                'catalog_version' => $current['index']['catalog_version'],
                'last_checked_at' => $now,
                'last_successful_sync' => $metadata['last_successful_sync'] ?? $now,
                'status' => 'not_modified',
                'etag' => $responseEtag ?? $etag,
            ]);
            $this->writeCatalog($current, $newMetadata);

            return $current;
        }
        if ($indexResponse->status !== 200) {
            throw new RegistryException("Le registre a répondu avec le statut HTTP {$indexResponse->status} pour l’index.");
        }

        $index = $this->validator->decodeIndex($indexResponse->body);
        $manifests = [];
        foreach ($index['services'] as $entry) {
            $response = $this->provider->fetchManifest($entry['manifest']);
            if ($response->status !== 200) {
                throw new RegistryException(
                    "Le registre a répondu avec le statut HTTP {$response->status} pour le service [{$entry['id']}]."
                );
            }
            $manifests[$entry['id']] = $this->validator->decodeManifest($response->body, $entry['id']);
        }

        $snapshot = $this->validator->validateSnapshot([
            'index' => $index,
            'manifests' => $manifests,
        ]);
        $this->assertCacheSize($snapshot);

        $responseEtag = $indexResponse->header('etag');
        if ($responseEtag !== null) {
            $this->assertValidEtag($responseEtag);
        }
        $newMetadata = [
            'catalog_version' => $index['catalog_version'],
            'etag' => $responseEtag,
            'last_checked_at' => $now,
            'last_successful_sync' => $now,
            'status' => 'success',
        ];
        $this->writeCatalog($snapshot, $newMetadata);

        return $snapshot;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function readMetadata(): ?array
    {
        $envelope = $this->readCatalogEnvelope();
        if ($envelope !== null && $envelope['metadata'] !== null) {
            return $envelope['metadata'];
        }

        $path = $this->cachePath(self::METADATA_FILE);
        if (!is_file($path)) {
            return null;
        }
        if (is_link($path) || !is_readable($path)) {
            throw new RegistryException('Les métadonnées locales du catalogue sont illisibles ou invalides.');
        }

        try {
            $metadata = Json::fromFile($path, $this->existingCacheDirectory(), maxBytes: 65536);
        } catch (JsonException $exception) {
            throw new RegistryException('Impossible de lire les métadonnées locales du catalogue.', previous: $exception);
        }
        if (!is_array($metadata) || array_is_list($metadata)) {
            throw new RegistryException('Les métadonnées locales du catalogue sont invalides.');
        }

        return $this->validateMetadata($metadata);
    }

    /**
     * @return array{snapshot: array, metadata: array<string, mixed>|null}|null
     */
    private function readCatalogEnvelope(): ?array
    {
        $path = $this->cachePath(self::CATALOG_FILE);
        if (!is_file($path)) {
            return null;
        }
        if (is_link($path) || !is_readable($path)) {
            throw new RegistryException('Le cache local du catalogue est illisible ou invalide.');
        }

        try {
            $cached = Json::fromFile($path, $this->existingCacheDirectory(), maxBytes: self::MAX_CACHE_BYTES);
        } catch (JsonException $exception) {
            throw new RegistryException('Impossible de lire le cache local du catalogue.', previous: $exception);
        }
        if (!is_array($cached)) {
            throw new RegistryException('Le cache local du catalogue doit être un objet JSON.');
        }
        $snapshot = $this->validator->validateSnapshot($cached);
        $metadata = $cached['metadata'] ?? null;
        if ($metadata !== null) {
            if (!is_array($metadata) || array_is_list($metadata)) {
                throw new RegistryException('Les métadonnées intégrées au cache du catalogue sont invalides.');
            }
            $metadata = $this->validateMetadata($metadata);
        }

        return ['snapshot' => $snapshot, 'metadata' => $metadata];
    }

    /**
     * @param array<string, mixed> $metadata
     * @return array<string, mixed>
     */
    private function validateMetadata(array $metadata): array
    {
        if (array_key_exists('etag', $metadata) && $metadata['etag'] !== null) {
            $this->assertValidEtag($metadata['etag']);
        }
        if (
            !isset($metadata['catalog_version'])
            || !is_int($metadata['catalog_version'])
            || $metadata['catalog_version'] < 1
        ) {
            throw new RegistryException('La version enregistrée dans les métadonnées du catalogue est invalide.');
        }
        if (
            !isset($metadata['status'])
            || !in_array($metadata['status'], ['success', 'not_modified'], true)
        ) {
            throw new RegistryException('L’état enregistré dans les métadonnées du catalogue est invalide.');
        }
        foreach (['last_checked_at', 'last_successful_sync'] as $field) {
            if (
                !isset($metadata[$field])
                || !is_string($metadata[$field])
                || preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $metadata[$field]) !== 1
            ) {
                throw new RegistryException("La date [{$field}] des métadonnées du catalogue est invalide.");
            }
        }

        return $metadata;
    }

    /**
     * @param array<string, mixed> $snapshot
     * @param array<string, mixed> $metadata
     */
    private function writeCatalog(array $snapshot, array $metadata): void
    {
        $directory = $this->ensureCacheDirectory();
        $this->writeJson($directory, self::CATALOG_FILE, [
            'index' => $snapshot['index'],
            'manifests' => $snapshot['manifests'],
            'metadata' => $metadata,
        ]);
    }

    private function assertValidEtag(mixed $etag): void
    {
        if (!is_string($etag) || strlen($etag) > 512 || preg_match('/[\r\n\x00-\x1F\x7F]/', $etag) === 1) {
            throw new RegistryException('L’ETag enregistré dans le cache local est invalide.');
        }
    }

    /**
     * @param array<string, mixed> $snapshot
     */
    private function assertCacheSize(array $snapshot): void
    {
        try {
            $encoded = Json::encode($snapshot, Json::DEFAULT_ENCODE_FLAGS | JSON_PRETTY_PRINT);
        } catch (JsonException $exception) {
            throw new RegistryException('Impossible d’encoder le catalogue validé.', previous: $exception);
        }
        if (strlen($encoded) + 1 > self::MAX_CACHE_BYTES) {
            throw new RegistryException('Le catalogue dépasse la taille maximale autorisée pour le cache local.');
        }
    }

    private function ensureCacheDirectory(): string
    {
        if (is_link($this->cacheDirectory)) {
            throw new RegistryException('Le répertoire du cache du catalogue ne peut pas être un lien symbolique.');
        }
        if (
            !is_dir($this->cacheDirectory)
            && !mkdir($this->cacheDirectory, 0750, true)
            && !is_dir($this->cacheDirectory)
        ) {
            throw new RegistryException('Impossible de créer le répertoire du cache du catalogue.');
        }
        $directory = realpath($this->cacheDirectory);
        if ($directory === false || !is_dir($directory) || !is_writable($directory)) {
            throw new RegistryException('Le répertoire du cache du catalogue est inaccessible en écriture.');
        }

        return $directory;
    }

    private function existingCacheDirectory(): string
    {
        $directory = realpath($this->cacheDirectory);
        if ($directory === false || !is_dir($directory) || is_link($this->cacheDirectory)) {
            throw new RegistryException('Le répertoire du cache local du catalogue est absent ou invalide.');
        }

        return $directory;
    }

    private function cachePath(string $file): string
    {
        return rtrim($this->cacheDirectory, '/\\') . DIRECTORY_SEPARATOR . $file;
    }

    /**
     * @param array<string, mixed> $value
     */
    private function writeJson(string $directory, string $filename, array $value): void
    {
        $path = $directory . DIRECTORY_SEPARATOR . $filename;
        if (is_link($path)) {
            throw new RegistryException('Un fichier du cache local ne peut pas être un lien symbolique.');
        }
        try {
            Json::toFile($path, $value, $directory);
        } catch (JsonException $exception) {
            throw new RegistryException("Impossible d’enregistrer le fichier local [{$filename}].", previous: $exception);
        }
    }
}
