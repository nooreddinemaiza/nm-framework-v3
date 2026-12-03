<?php

declare(strict_types=1);

namespace Core\View\Component;

class TabsContainer extends Component
{
    private array $tabs = [];
    private array $currentTab = [];
    private bool $isRendering = false;

    protected function getViewName(): string
    {
        return 'components.tabsContainer';
    }

    protected function getViewData(): array
    {
        return array_merge([
            'tabs' => $this->tabs,
            'active' => $this->data['active'] ?? 0,
            'variant' => $this->data['variant'] ?? 'default',
            'attributes' => $this->data['attributes'] ?? [],
        ], $this->data);
    }

    /**
     * Démarre un nouvel onglet
     */
    public function startTab(string $label, string $icon = '', ?string $badge = null): static
    {
        // Si un onglet est déjà en cours, on le termine automatiquement
        if (!empty($this->currentTab)) {
            $this->endTab();
        }

        $this->currentTab = [
            'label' => $label,
            'icon' => $icon,
            'badge' => $badge,
            'content' => '',
        ];

        ob_start();
        return $this;
    }

    /**
     * Termine l'onglet courant
     */
    public function endTab(): static
    {
        if (!empty($this->currentTab)) {
            $this->currentTab['content'] = ob_get_clean();
            $this->tabs[] = $this->currentTab;
            $this->currentTab = [];
        }
        return $this;
    }

    /**
     * Rend le contenu des onglets
     */
    public function render(): string
    {
        if ($this->isRendering) {
            throw new \RuntimeException('Rendu récursif de TabsContainer détecté.');
        }

        if (!empty($this->currentTab)) {
            $this->endTab();
        }

        $this->isRendering = true;
        try {
            $this->data['tabs'] = $this->tabs;
            return parent::render();
        } finally {
            $this->isRendering = false;
        }
    }

    public function __toString(): string
    {
        return $this->render();
    }
}
