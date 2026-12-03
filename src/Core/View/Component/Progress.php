<?php
declare(strict_types=1);

namespace Core\View\Component;

class Progress extends Component
{
    protected function getViewName(): string
    {
        return 'components.progress';
    }

    protected function getViewData(): array
    {
        return array_merge([
            'value' => 0,
            'max' => 100,
            'variant' => 'primary',
            'size' => 'md',
            'showLabel' => true,
            'labelFormat' => '%s%%',
            'animated' => false,
            'attributes' => [],
        ], $this->data);
    }
}