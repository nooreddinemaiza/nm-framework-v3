<?php

declare(strict_types=1);

namespace Core\View\Component;


class Section extends Component
{
    protected function getViewName(): string
    {
        return 'components.section';
    }

    protected function getViewData(): array
    {
        return array_merge([
            'title' => null,
            'subtitle' => null,
            'variant' => 'default',
            'attributes' => [],
            'padding' => 'md',
        ], $this->data);
    }
}
