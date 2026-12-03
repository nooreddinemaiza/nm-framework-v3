<?php
declare(strict_types=1);

namespace Core\View\Component;

class Radio extends Component
{
    protected function getViewName(): string
    {
        return 'components.radio';
    }

    protected function getViewData(): array
    {
        return array_merge([
            'name' => '',
            'value' => '',
            'checked' => false,
            'label' => '',
            'required' => false,
            'disabled' => false,
            'error' => null,
            'attributes' => [],
        ], $this->data);
    }
}