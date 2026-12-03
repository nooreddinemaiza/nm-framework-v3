<?php
declare(strict_types=1);

namespace Core\View\Component;

class Col extends Component
{
    protected function getViewName(): string
    {
        return 'components.col';
    }

    protected function getViewData(): array
    {
        return array_merge([
            'sm' => null,
            'md' => null,
            'lg' => null,
            'xl' => null,
            'auto' => false,
            'attributes' => [],
        ], $this->data);
    }
}