<?php
declare(strict_types=1);

namespace Core\View\Component;

class Skeleton extends Component
{
    protected function getViewName(): string
    {
        return 'components.skeleton';
    }

    protected function getViewData(): array
    {
        return array_merge([
            'name' => '',
            'id' => '',
            'checked' => false,
            'value' => 'on',
            'label' => '',
            'required' => false,
            'disabled' => false,
            'error' => null,
            'attributes' => [],
            'size' => 'md', // sm, md, lg
            'color' => 'primary',
        ], $this->data);
    }
}