<?php
declare(strict_types=1);

namespace Core\View\Component;

class Badge extends Component
{
    protected function getViewName(): string
    {
        return 'components.badge';
    }

    protected function getViewData(): array
    {
        return array_merge([
            'label'   => '',
            'variant' => 'secondary',
            'pill'    => false,
        ], $this->data);
    }
}
