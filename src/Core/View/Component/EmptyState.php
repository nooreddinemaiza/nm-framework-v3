<?php
declare(strict_types=1);

namespace Core\View\Component;

class EmptyState extends Component
{
    protected function getViewName(): string
    {
        return 'components.empty-state';
    }

    protected function getViewData(): array
    {
        return array_merge([
            'size' => 'md',
            'variant' => 'primary',
            'label' => 'Chargement...',
            'showLabel' => true,
            'attributes' => [],
        ], $this->data);
    }
}