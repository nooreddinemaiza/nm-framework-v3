<?php
declare(strict_types=1);

namespace Core\View\Component;

class Accordion extends Component
{
    protected function getViewName(): string
    {
        return 'components.accordion';
    }

    protected function getViewData(): array
    {
        return array_merge([
            'items' => [],
            'multiple' => false,
            'active' => 0,
            'attributes' => [],
        ], $this->data);
    }
}