<?php

declare(strict_types=1);

namespace Core\Http;

use ArrayIterator;
use Countable;
use IteratorAggregate;
use Traversable;

/**
 * Normalise $_FILES (dont la structure imbriquée diffère selon qu'un champ est
 * `<input name="avatar">` ou `<input name="photos[]" multiple>`) en une structure
 * uniforme d'objets UploadedFile, éventuellement imbriqués selon l'input d'origine.
 *
 * @implements IteratorAggregate<string, UploadedFile|array>
 */
final class FileBag implements Countable, IteratorAggregate
{
    /** @var array<string, UploadedFile|array> */
    private array $files = [];

    /**
     * @param array<string, mixed> $files Structure brute façon $_FILES
     */
    public function __construct(array $files = [])
    {
        foreach ($files as $key => $value) {
            $this->set((string) $key, $this->convert($value));
        }
    }

    public function set(string $key, UploadedFile|array $value): void
    {
        $this->files[$key] = $value;
    }

    public function get(string $key): UploadedFile|array|null
    {
        return $this->files[$key] ?? null;
    }

    public function has(string $key): bool
    {
        return isset($this->files[$key]);
    }

    public function remove(string $key): void
    {
        unset($this->files[$key]);
    }

    /**
     * @return array<string, UploadedFile|array>
     */
    public function all(): array
    {
        return $this->files;
    }

    public function count(): int
    {
        return count($this->files);
    }

    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->files);
    }

    // -------------------------------------------------------------------------
    // Alias — vocabulaire "upload" plus naturel côté controllers
    // (ex : $request->files()->file('avatar') / hasFile('avatar'))
    // -------------------------------------------------------------------------

    /**
     * Alias de get().
     */
    public function file(string $key): UploadedFile|array|null
    {
        return $this->get($key);
    }

    /**
     * Alias de has().
     */
    public function hasFile(string $key): bool
    {
        return $this->has($key);
    }

    /**
     * Alias de all().
     *
     * @return array<string, UploadedFile|array>
     */
    public function files(): array
    {
        return $this->all();
    }

    /**
     * @param mixed $data Une entrée brute de $_FILES pour un seul champ.
     */
    private function convert(mixed $data): UploadedFile|array
    {
        if (!is_array($data)) {
            return [];
        }

        // Cas "input multiple" : $_FILES['photos']['name'] est lui-même un tableau.
        if (isset($data['name']) && is_array($data['name'])) {
            return $this->convertNested($data);
        }

        // Cas fichier unique standard.
        if (array_key_exists('name', $data)) {
            return new UploadedFile(
                originalName: (string) ($data['name'] ?? ''),
                clientMimeType: (string) ($data['type'] ?? ''),
                size: (int) ($data['size'] ?? 0),
                tmpPath: (string) ($data['tmp_name'] ?? ''),
                error: (int) ($data['error'] ?? UPLOAD_ERR_NO_FILE),
            );
        }

        // Structure déjà imbriquée manuellement (utile en tests).
        $result = [];
        foreach ($data as $key => $value) {
            $result[$key] = $this->convert($value);
        }

        return $result;
    }

    /**
     * @param array{name: array, type?: array, size?: array, tmp_name?: array, error?: array} $data
     */
    private function convertNested(array $data): array
    {
        $result = [];

        foreach ($data['name'] as $key => $name) {
            $result[$key] = $this->convert([
                'name'     => $name,
                'type'     => $data['type'][$key] ?? '',
                'size'     => $data['size'][$key] ?? 0,
                'tmp_name' => $data['tmp_name'][$key] ?? '',
                'error'    => $data['error'][$key] ?? UPLOAD_ERR_NO_FILE,
            ]);
        }

        return $result;
    }
}