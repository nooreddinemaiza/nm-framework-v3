<?php

declare(strict_types=1);

namespace Core\View\Page;

use Core\View\ViewFactory;
use Stringable;

/**
 * Une page prête à être produite : un type (la « touche »), des données,
 * des méta-données et des assets. Se rend via le système de vues.
 */
final class Page implements Stringable
{
    private ?string $title = null;
    private ?string $description = null;
    private ?string $canonical = null;
    private int $status = 200;

    /** @var list<array> */
    private array $styles = [];

    /** @var list<array> */
    private array $scripts = [];

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        private readonly ViewFactory $factory,
        private readonly PageType $type,
        private array $data = [],
    ) {
        if (isset($data['title']) && is_string($data['title'])) {
            $this->title = $data['title'];
        }
        if (isset($data['description']) && is_string($data['description'])) {
            $this->description = $data['description'];
        }
    }

    public function type(): PageType
    {
        return $this->type;
    }

    public function title(?string $title = null): static|string|null
    {
        if (func_num_args() === 0) {
            return $this->title;
        }

        $this->title = $title;

        return $this;
    }

    public function description(?string $description = null): static|string|null
    {
        if (func_num_args() === 0) {
            return $this->description;
        }

        $this->description = $description;

        return $this;
    }

    public function canonical(?string $url = null): static|string|null
    {
        if (func_num_args() === 0) {
            return $this->canonical;
        }

        $this->canonical = $url;

        return $this;
    }

    public function status(?int $status = null): static|int
    {
        if ($status === null) {
            return $this->status;
        }

        $this->status = $status;

        return $this;
    }

    public function with(string $key, mixed $value): static
    {
        $this->data[$key] = $value;

        return $this;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function withData(array $data): static
    {
        $this->data = [...$this->data, ...$data];

        return $this;
    }

    public function style(string $type, string $filename, array $attributes = [], bool $versioned = true): static
    {
        $this->styles[] = [
            'type' => $type,
            'filename' => $filename,
            'attributes' => $attributes,
            'versioned' => $versioned,

        ];

        return $this;
    }

    public function script(string $type, string $filename, array $attributes = [], bool $versioned = true): static
    {
        $this->scripts[] = [
            'type' => $type,
            'filename' => $filename,
            'attributes' => $attributes,
            'versioned' => $versioned,

        ];

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function data(): array
    {
        return $this->data;
    }

    public function render(): string
    {
        $this->type->configure($this);

        $meta = $this->factory->meta();
        if ($this->title !== null) {
            $meta->title($this->title);
        }
        if ($this->description !== null) {
            $meta->description($this->description);
        }
        if ($this->canonical !== null) {
            $meta->canonical($this->canonical);
        }
        $assets = $this->factory->assets();
        foreach ($this->styles as $style) {
            $assets->style(
                $style['type'],
                $style['filename'],
                $style['attributes '] ?? [],
                $style['versioned '] ?? true,

            );
        }
        foreach ($this->scripts as $script) {
            $assets->script(
                $script['type'],
                $script['filename'],
                $script['attributes '] ?? [],
                $script['versioned '] ?? true,

            );
        }

        $data = [
            ...$this->type->defaults(),
            ...$this->data,
            'page' => $this,
            'pageTitle' => $this->title,
        ];

        try {
            return $this->factory->renderWithLayout(
                $this->type->layout(),
                $this->type->view(),
                $data
            );
        } finally {
            $this->factory->layouts()->clearCurrent();
        }
    }

    public function __toString(): string
    {
        return $this->render();
    }
}
