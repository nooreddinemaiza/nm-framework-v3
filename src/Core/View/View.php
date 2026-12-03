<?php

declare(strict_types=1);

namespace Core\View;

use Stringable;

final class View implements Stringable
{
    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        private readonly ViewFactory $factory,
        private readonly string $name,
        private array $data = [],
    ) {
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

    public function render(): string
    {
        return $this->factory->renderView($this->name, $this->data);
    }

    public function __toString(): string
    {
        return $this->render();
    }

    public function getName(): string
    {
        return $this->name;
    }

    /**
     * @return array<string, mixed>
     */
    public function getData(): array
    {
        return $this->data;
    }
}
