<?php
declare(strict_types=1);

namespace Core\View\Component;

class Row extends Component
{
    protected function getViewName(): string
    {
        return 'components.row';
    }

    protected function getViewData(): array
    {
        return array_merge([
            'align' => 'start',
            'justify' => 'start',
            'gutter' => 'md',
            'attributes' => [],
        ], $this->data);
    }
}