<?php

declare(strict_types=1);

namespace Core\View\Layout;

use Core\View\ViewFactory;

final class Layout
{
    private string $name;
    private ViewFactory $factory;
    /** @var array<string, string> */
    private array $sections = [];
    /** @var array<string, bool> */
    private array $sectionStarted = [];
    private ?string $currentSection = null;
    /** @var array<string, mixed> */
    private array $data = [];

    public function __construct(ViewFactory $factory, string $name)
    {
        $this->factory = $factory;
        $this->name = $name;
    }

    /**
     * Démarre une section
     */
    public function startSection(string $name): void
    {
        if ($this->currentSection !== null) {
            $this->endSection();
        }

        $this->currentSection = $name;
        $this->sectionStarted[$name] = true;
        ob_start();
    }

    /**
     * Termine une section
     */
    public function endSection(): void
    {
        if ($this->currentSection === null) {
            throw new \RuntimeException('Aucune section démarrée');
        }

        $content = ob_get_clean();
        $this->sections[$this->currentSection] = $content ?? '';
        $this->sectionStarted[$this->currentSection] = false;
        $this->currentSection = null;
    }

    /**
     * Rend le contenu d'une section
     */
    public function yieldSection(string $name, string $default = ''): string
    {
        return $this->sections[$name] ?? $default;
    }

    /**
     * Définit une section avec son contenu directement
     */
    public function section(string $name, string $content): void
    {
        $this->sections[$name] = $content;
    }

    /**
     * Vérifie si une section existe
     */
    public function hasSection(string $name): bool
    {
        return isset($this->sections[$name]);
    }

    /**
     * Vérifie si une section a du contenu
     */
    public function hasContent(string $name): bool
    {
        $content = $this->sections[$name] ?? '';
        return trim($content) !== '';
    }

    /**
     * Définit des données pour le layout
     */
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
        $this->data = array_merge($this->data, $data);
        return $this;
    }

    /**
     * Rend le layout complet avec ses sections
     */
public function render(array $data = []): string
{
    $renderData = array_merge($this->data, $data);
    $renderData['layout'] = $this;
    $renderData['__layout'] = $this; 
    return $this->factory->render($this->name, $renderData);
}
    public function getName(): string
    {
        return $this->name;
    }

    public function __toString(): string
    {
        return $this->render();
    }
}
