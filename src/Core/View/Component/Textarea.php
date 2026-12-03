<?php
declare(strict_types=1);

namespace Core\View\Component;

class Textarea extends Component
{
    protected function getViewName(): string
    {
        return 'components.textarea';
    }

    protected function getViewData(): array
    {
        return array_merge([
            'name' => '',
            'id' => '',
            'value' => '',
            'placeholder' => '',
            'rows' => 4,
            'cols' => 50,
            'required' => false,
            'disabled' => false,
            'readonly' => false,
            'error' => null,
            'label' => null,
            'attributes' => [],
        ], $this->data);
    }
}