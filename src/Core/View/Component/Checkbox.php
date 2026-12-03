<?php
declare(strict_types=1);

namespace Core\View\Component;

class Checkbox extends Component
{
    protected function getViewName(): string
    {
        return 'components.checkbox';
    }

    protected function getViewData(): array
    {
        return array_merge([
            'id'         => null,
            'name'       => '',
            'value'      => '1',
            'checked'    => false,
            'required'    => false,
            'disabled'   => false,
            'label'      => '',
            'error'      => '',
            'attributes' => [],
        ], $this->data);
    }
}
