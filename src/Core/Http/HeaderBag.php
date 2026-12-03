<?php

declare(strict_types=1);

namespace Core\Http;

use ArrayIterator;
use Countable;
use InvalidArgumentException;
use IteratorAggregate;
use Traversable;

/**
 * Conteneur de headers HTTP. Les noms sont insensibles à la casse et "_"/"-" sont
 * traités comme équivalents (ex: get('content-type') === get('Content_Type')),
 * pour coller au comportement de $_SERVER (HTTP_CONTENT_TYPE) comme des vrais headers HTTP.
 *
 * @implements IteratorAggregate<string, list<string>>
 */
final class HeaderBag implements Countable, IteratorAggregate
{
    /**
     * @var array<string, array{name: string, values: list<string>}> indexé par nom normalisé
     */
    private array $headers = [];

    /**
     * @param array<string, string|list<string>> $headers
     * @param bool $strict Valide noms et valeurs (injection d'entêtes via CR/LF/NUL). À activer pour les
     *        entêtes de RÉPONSE ; laissé à false pour les entêtes entrants, qui viennent du serveur web.
     */
    public function __construct(array $headers = [], private readonly bool $strict = false)
    {
        foreach ($headers as $name => $value) {
            $this->set((string) $name, $value);
        }
    }

    public function set(string $name, string|array $value, bool $replace = true): self
    {
        $normalized = $this->normalize($name);
        $values     = is_array($value) ? array_values($value) : [$value];

        if ($this->strict) {
            $this->assertValid($name, $values);
        }

        if (!$replace && isset($this->headers[$normalized])) {
            $this->headers[$normalized]['values'] = [
                ...$this->headers[$normalized]['values'],
                ...$values,
            ];

            return $this;
        }

        $this->headers[$normalized] = [
            'name'   => $this->canonicalize($name),
            'values' => $values,
        ];
        return $this;
    }

    public function get(string $name, ?string $default = null): ?string
    {
        $normalized = $this->normalize($name);

        return $this->headers[$normalized]['values'][0] ?? $default;
    }

    /**
     * @return list<string>
     */
    public function getAll(string $name): array
    {
        return $this->headers[$this->normalize($name)]['values'] ?? [];
    }

    public function has(string $name): bool
    {
        return isset($this->headers[$this->normalize($name)]);
    }

    public function remove(string $name): void
    {
        unset($this->headers[$this->normalize($name)]);
    }

    /**
     * @return array<string, list<string>> nom canonique (ex: "Content-Type") => valeurs
     */
    public function all(): array
    {
        $result = [];

        foreach ($this->headers as $entry) {
            $result[$entry['name']] = $entry['values'];
        }

        return $result;
    }

    public function count(): int
    {
        return count($this->headers);
    }

    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->all());
    }

    /**
     * @param list<mixed> $values
     *
     * @throws InvalidArgumentException
     */
    private function assertValid(string $name, array $values): void
    {
        // "token" RFC 9110 : aucun espace, séparateur ni caractère de contrôle dans le nom.
        if (preg_match('/^[A-Za-z0-9!#$%&\'*+.^_`|~-]+$/D', $name) !== 1) {
            throw new InvalidArgumentException("Nom d'entête HTTP invalide [{$name}].");
        }

        foreach ($values as $value) {
            if (!is_string($value) || preg_match('/[\r\n\0]/', $value) === 1) {
                throw new InvalidArgumentException("Valeur invalide pour l'entête [{$name}] (CR, LF ou NUL interdits).");
            }
        }
    }

    private function normalize(string $name): string
    {
        return strtolower(str_replace('_', '-', $name));
    }

    private function canonicalize(string $name): string
    {
        $name = str_replace('_', '-', strtolower($name));

        return implode('-', array_map(ucfirst(...), explode('-', $name)));
    }
}