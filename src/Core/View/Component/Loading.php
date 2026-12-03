<?php
declare(strict_types=1);

namespace Core\View\Component;

class Loading extends Component
{
    protected function getViewName(): string
    {
        return 'components.loading';
    }

    protected function getViewData(): array
    {
        return array_merge([
            'size' => 'md', // xs | sm | md | lg | xl
            'variant' => 'primary',
            'label' => 'Chargement...',
            'showLabel' => true,
            'type' => 'spinner', // spinner | dots | pulse | bar
            'overlay' => false,
            'attributes' => [],
        ], $this->data);
    }
}