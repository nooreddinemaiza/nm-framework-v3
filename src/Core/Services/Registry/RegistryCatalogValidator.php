<?php

declare(strict_types=1);

namespace Core\Services\Registry;

use DateTimeImmutable;
use Throwable;

final class RegistryCatalogValidator
{
    public function __construct(private readonly int $maxDocumentBytes = 1048576)
    {
        if ($maxDocumentBytes < 1024 || $maxDocumentBytes > 10485760) {
            throw new \InvalidArgumentException('La taille maximale d’un document du registre est invalide.');
        }
    }

    /**
     * @return array{catalog_version: int, updated_at: string, services: list<array{id: string, manifest: string}>}
     */
    public function decodeIndex(string $json): array
    {
        $decoded = $this->decodeDocument($json);
        if (!is_array($decoded) || array_is_list($decoded)) {
            throw new RegistryException('L’index du registre doit être un objet JSON.');
        }
        if (!isset($decoded['catalog_version']) || !is_int($decoded['catalog_version']) || $decoded['catalog_version'] < 1) {
            throw new RegistryException('La version de catalogue est invalide.');
        }
        $updatedAt = $decoded['updated_at'] ?? null;
        if (!is_string($updatedAt) || !$this->isDateTime($updatedAt)) {
            throw new RegistryException('La date de mise à jour du catalogue est invalide.');
        }
        $entries = $decoded['services'] ?? null;
        if (!is_array($entries) || !array_is_list($entries)) {
            throw new RegistryException('La liste des services du catalogue est invalide.');
        }

        $services = [];
        $ids = [];
        foreach ($entries as $entry) {
            if (!is_array($entry) || array_is_list($entry)) {
                throw new RegistryException('Une entrée de service dans l’index est invalide.');
            }
            $id = $entry['id'] ?? null;
            $manifest = $entry['manifest'] ?? null;
            if (!is_string($id)
                || !$this->isServiceId($id)
                || in_array($id, $ids, true)
                || !is_string($manifest)
                || !$this->isSafeReference($manifest)) {
                throw new RegistryException('Une entrée de service dans l’index contient un identifiant ou un manifeste invalide.');
            }
            $ids[] = $id;
            $services[] = ['id' => $id, 'manifest' => $manifest];
        }

        return [
            'catalog_version' => $decoded['catalog_version'],
            'updated_at' => $updatedAt,
            'services' => $services,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function decodeManifest(string $json, string $expectedId): array
    {
        $manifest = $this->decodeDocument($json);
        if (!is_array($manifest) || array_is_list($manifest)) {
            throw new RegistryException("Le manifeste [{$expectedId}] doit être un objet JSON.");
        }
        if (($manifest['manifest_version'] ?? null) !== 1) {
            throw new RegistryException("Le format du manifeste [{$expectedId}] n’est pas pris en charge.");
        }
        if (($manifest['id'] ?? null) !== $expectedId) {
            throw new RegistryException("L’identifiant du manifeste ne correspond pas à [{$expectedId}].");
        }
        foreach (['name', 'description', 'author'] as $field) {
            if (!isset($manifest[$field]) || !is_string($manifest[$field]) || trim($manifest[$field]) === '') {
                throw new RegistryException("Le champ [{$field}] du manifeste [{$expectedId}] est invalide.");
            }
        }

        $version = $manifest['version'] ?? null;
        if (!is_string($version) || !$this->isSemanticVersion($version)) {
            throw new RegistryException("La version du manifeste [{$expectedId}] est invalide.");
        }
        $this->validateHttpsUrl($manifest['repository'] ?? null, 'repository', $expectedId);

        $framework = $manifest['framework'] ?? null;
        if (!is_array($framework)
            || !isset($framework['min_version'])
            || !is_string($framework['min_version'])
            || !$this->isSemanticVersion($framework['min_version'])) {
            throw new RegistryException("La compatibilité framework du manifeste [{$expectedId}] est invalide.");
        }
        if (array_key_exists('max_version', $framework)
            && $framework['max_version'] !== null
            && (!is_string($framework['max_version']) || !$this->isSemanticVersion($framework['max_version']))) {
            throw new RegistryException("La version maximale du framework pour [{$expectedId}] est invalide.");
        }

        $package = $manifest['package'] ?? null;
        if (!is_array($package) || array_is_list($package)) {
            throw new RegistryException("Le champ [package] du manifeste [{$expectedId}] doit être un objet JSON.");
        }
        if (($package['type'] ?? null) !== 'zip') {
            throw new RegistryException("Le champ [package.type] du manifeste [{$expectedId}] doit valoir [zip].");
        }
        if (!is_string($package['url'] ?? null)) {
            throw new RegistryException("Le champ [package.url] du manifeste [{$expectedId}] doit être une URL HTTPS.");
        }
        if (!is_string($package['sha256'] ?? null)
            || preg_match('/^[a-f0-9]{64}$/i', $package['sha256']) !== 1) {
            throw new RegistryException("Le champ [package.sha256] du manifeste [{$expectedId}] doit contenir 64 caractères hexadécimaux.");
        }
        if (!is_string($package['key_id'] ?? null)
            || preg_match('/^[A-Za-z0-9._-]{1,64}$/', $package['key_id']) !== 1) {
            throw new RegistryException("Le champ [package.key_id] du manifeste [{$expectedId}] est absent ou invalide.");
        }
        if (!is_string($package['signature'] ?? null)
            || trim($package['signature']) === ''
            || strlen($package['signature']) > 8192) {
            throw new RegistryException("Le champ [package.signature] du manifeste [{$expectedId}] est absent ou dépasse la taille maximale.");
        }
        $decodedSignature = base64_decode($package['signature'], true);
        if ($decodedSignature === false || base64_encode($decodedSignature) !== $package['signature']) {
            throw new RegistryException("Le champ [package.signature] du manifeste [{$expectedId}] doit être un Base64 standard sans espaces ni retours à la ligne.");
        }
        $this->validateHttpsUrl($package['url'], 'package.url', $expectedId);

        $status = $manifest['status'] ?? null;
        if (!is_string($status) || !in_array($status, ['stable', 'beta', 'deprecated', 'removed'], true)) {
            throw new RegistryException("Le statut du manifeste [{$expectedId}] est invalide.");
        }
        $publishedAt = $manifest['published_at'] ?? null;
        if (!is_string($publishedAt) || !$this->isDateTime($publishedAt)) {
            throw new RegistryException("La date de publication du manifeste [{$expectedId}] est invalide.");
        }

        $extensions = $manifest['extensions'] ?? [];
        if (!is_array($extensions) || !array_is_list($extensions)) {
            throw new RegistryException("Les extensions du manifeste [{$expectedId}] sont invalides.");
        }
        foreach ($extensions as $extension) {
            if (!is_string($extension) || preg_match('/^[A-Za-z0-9_]+$/', $extension) !== 1) {
                throw new RegistryException("Une extension du manifeste [{$expectedId}] est invalide.");
            }
        }

        $dependencies = $manifest['dependencies'] ?? [];
        if (!is_array($dependencies) || !array_is_list($dependencies)) {
            throw new RegistryException("Les dépendances du manifeste [{$expectedId}] sont invalides.");
        }
        foreach ($dependencies as $dependency) {
            if (!is_string($dependency) || !$this->isServiceId($dependency) || $dependency === $expectedId) {
                throw new RegistryException("Une dépendance du manifeste [{$expectedId}] est invalide.");
            }
        }

        $manifest['package']['sha256'] = strtolower($package['sha256']);
        return $manifest;
    }

    /**
     * @param array<string, mixed> $snapshot
     * @return array{index: array{catalog_version: int, updated_at: string, services: list<array{id: string, manifest: string}>}, manifests: array<string, array<string, mixed>>}
     */
    public function validateSnapshot(array $snapshot): array
    {
        $index = $snapshot['index'] ?? null;
        $manifests = $snapshot['manifests'] ?? null;
        if (!is_array($index)
            || !is_array($manifests)
            || ($manifests !== [] && array_is_list($manifests))) {
            throw new RegistryException('La copie locale du catalogue est invalide.');
        }
        $index = $this->decodeIndex(json_encode($index, JSON_THROW_ON_ERROR));
        if (count($manifests) !== count($index['services'])) {
            throw new RegistryException('La copie locale ne contient pas tous les manifestes référencés.');
        }

        $validatedManifests = [];
        foreach ($index['services'] as $entry) {
            $manifest = $manifests[$entry['id']] ?? null;
            if (!is_array($manifest)) {
                throw new RegistryException("Le manifeste [{$entry['id']}] est absent de la copie locale.");
            }
            $validatedManifests[$entry['id']] = $this->decodeManifest(
                json_encode($manifest, JSON_THROW_ON_ERROR),
                $entry['id']
            );
        }

        return ['index' => $index, 'manifests' => $validatedManifests];
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeDocument(string $json): array
    {
        if (strlen($json) > $this->maxDocumentBytes) {
            throw new RegistryException('Un document du registre dépasse la taille maximale autorisée.');
        }
        try {
            $decoded = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new RegistryException('Un document du registre contient un JSON invalide.', previous: $exception);
        }
        if (!is_array($decoded)) {
            throw new RegistryException('Un document du registre doit être un objet JSON.');
        }

        return $decoded;
    }

    private function validateHttpsUrl(mixed $url, string $field, string $id): void
    {
        $parts = is_string($url) ? parse_url($url) : false;
        if (!is_array($parts)
            || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || !isset($parts['host'])
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['fragment'])) {
            throw new RegistryException("L’URL [{$field}] du manifeste [{$id}] doit être HTTPS.");
        }
    }

    private function isDateTime(string $value): bool
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/', $value) !== 1) {
            return false;
        }
        $parsed = date_parse($value);
        if (($parsed['warning_count'] ?? 0) > 0 || ($parsed['error_count'] ?? 0) > 0) {
            return false;
        }
        try {
            new DateTimeImmutable($value);
            return true;
        } catch (Throwable) {
            return false;
        }
    }

    private function isServiceId(string $id): bool
    {
        return strlen($id) <= 64 && preg_match('/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/', $id) === 1;
    }

    private function isSemanticVersion(string $version): bool
    {
        return preg_match('/^\d+\.\d+\.\d+(?:-[0-9A-Za-z.-]+)?(?:\+[0-9A-Za-z.-]+)?$/', $version) === 1;
    }

    private function isSafeReference(string $reference): bool
    {
        if ($reference === ''
            || str_starts_with($reference, '/')
            || str_contains($reference, '\\')
            || str_contains($reference, '%')
            || str_contains($reference, ':')
            || str_contains($reference, '?')
            || str_contains($reference, '#')
            || preg_match('/^[A-Za-z0-9._\/-]+$/', $reference) !== 1) {
            return false;
        }
        foreach (explode('/', $reference) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return false;
            }
        }

        return true;
    }
}
