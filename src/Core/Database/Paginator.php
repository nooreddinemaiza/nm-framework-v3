<?php

declare(strict_types=1);

namespace Core\Database;

use ArrayIterator;
use Countable;
use IteratorAggregate;
use JsonSerializable;
use Traversable;

/**
 * @implements IteratorAggregate<int, mixed>
 */
final class Paginator implements Countable, IteratorAggregate, JsonSerializable
{
    /**
     * @param list<mixed>          $items
     * @param array<string, mixed> $query Paramètres à conserver dans les liens (recherche, filtres, tri...)
     */
    public function __construct(
        private readonly array $items,
        private readonly int $total,
        private readonly int $perPage,
        private readonly int $currentPage,
        private readonly string $path = '',
        private readonly array $query = [],
        private readonly string $pageName = 'page',
    ) {
    }

    /**
     * Retourne une copie qui sait générer des URLs : $paginator->withPath('/users', $_GET).
     * Le paramètre de page éventuellement présent dans $query est ignoré.
     *
     * @param array<string, mixed> $query
     */
    public function withPath(string $path, array $query = [], string $pageName = 'page'): self
    {
        unset($query[$pageName]);

        return new self($this->items, $this->total, $this->perPage, $this->currentPage, $path, $query, $pageName);
    }

    /**
     * @return list<mixed>
     */
    public function items(): array
    {
        return $this->items;
    }

    public function total(): int
    {
        return $this->total;
    }

    public function perPage(): int
    {
        return $this->perPage;
    }

    public function currentPage(): int
    {
        return $this->currentPage;
    }

    public function lastPage(): int
    {
        return max(1, (int) ceil($this->total / max(1, $this->perPage)));
    }

    public function hasMorePages(): bool
    {
        return $this->currentPage < $this->lastPage();
    }

    public function hasPages(): bool
    {
        return $this->lastPage() > 1;
    }

    public function onFirstPage(): bool
    {
        return $this->currentPage <= 1;
    }

    public function onLastPage(): bool
    {
        return !$this->hasMorePages();
    }

    public function previousPage(): ?int
    {
        return $this->onFirstPage() ? null : $this->currentPage - 1;
    }

    public function nextPage(): ?int
    {
        return $this->hasMorePages() ? $this->currentPage + 1 : null;
    }

    /** Numéro (1-based) du premier élément de la page, null si la page est vide. */
    public function from(): ?int
    {
        return $this->items === [] ? null : ($this->currentPage - 1) * $this->perPage + 1;
    }

    /** Numéro (1-based) du dernier élément de la page, null si la page est vide. */
    public function to(): ?int
    {
        $from = $this->from();

        return $from === null ? null : $from + count($this->items) - 1;
    }

    public function count(): int
    {
        return count($this->items);
    }

    public function isEmpty(): bool
    {
        return $this->items === [];
    }

    public function isNotEmpty(): bool
    {
        return $this->items !== [];
    }

    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->items);
    }

    /**
     * Applique $callback à chaque élément et retourne un nouveau Paginator
     * (utile pour transformer des modèles en DTO / tableaux d'API).
     */
    public function map(callable $callback): self
    {
        return new self(
            array_map($callback, $this->items),
            $this->total,
            $this->perPage,
            $this->currentPage,
            $this->path,
            $this->query,
            $this->pageName,
        );
    }

    /**
     * Fenêtre de pages pour une barre de pagination. `null` = points de suspension.
     * Ex. (page 8/20, 2 de chaque côté) : [1, null, 6, 7, 8, 9, 10, null, 20]
     *
     * @return list<int|null>
     */
    public function pages(int $onEachSide = 2): array
    {
        $last = $this->lastPage();
        $start = max(1, $this->currentPage - $onEachSide);
        $end = min($last, $this->currentPage + $onEachSide);
        $pages = [];

        if ($start > 1) {
            $pages[] = 1;
            if ($start > 2) {
                $pages[] = null;
            }
        }

        for ($i = $start; $i <= $end; $i++) {
            $pages[] = $i;
        }

        if ($end < $last) {
            if ($end < $last - 1) {
                $pages[] = null;
            }
            $pages[] = $last;
        }

        return $pages;
    }

    public function url(int $page): string
    {
        $page = max(1, min($page, $this->lastPage()));
        $query = http_build_query($this->query + [$this->pageName => $page]);

        return $this->path . ($query === '' ? '' : '?' . $query);
    }

    public function previousPageUrl(): ?string
    {
        $page = $this->previousPage();

        return $page === null ? null : $this->url($page);
    }

    public function nextPageUrl(): ?string
    {
        $page = $this->nextPage();

        return $page === null ? null : $this->url($page);
    }

    /**
     * @return array{data: list<mixed>, meta: array{total: int, per_page: int, current_page: int, last_page: int, from: int|null, to: int|null, has_more_pages: bool}}
     */
    public function toArray(): array
    {
        return [
            'data' => $this->items,
            'meta' => [
                'total'          => $this->total,
                'per_page'       => $this->perPage,
                'current_page'   => $this->currentPage,
                'last_page'      => $this->lastPage(),
                'from'           => $this->from(),
                'to'             => $this->to(),
                'has_more_pages' => $this->hasMorePages(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
