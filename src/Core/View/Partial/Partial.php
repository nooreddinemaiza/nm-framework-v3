<?php
declare(strict_types=1);

namespace Core\View\Partial;

use Core\View\ViewFactory;

final class Partial
{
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

    public function withData(array $data): static
    {
        $this->data = array_merge($this->data, $data);
        return $this;
    }

    public function render(): string
    {
        return $this->factory->render($this->name, $this->data);
    }

    public function __toString(): string
    {
        return $this->render();
    }
}