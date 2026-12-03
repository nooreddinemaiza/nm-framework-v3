<?php

declare(strict_types=1);

namespace Core\View\Component;

class Avatar extends Component
{
    protected function getViewName(): string
    {
        return 'components.avatar';
    }

    protected function getViewData(): array
    {
        return array_merge([
            'src'      => null,
            'alt'      => '',
            'name'      => '',
            'size'     => 'md',
            'rounded'  => true,
            'initials' => '',
            'js' => false,
        ], $this->data);
    }
}
