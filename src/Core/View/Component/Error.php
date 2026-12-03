<?php
declare(strict_types=1);

namespace Core\View\Component;

class Error extends Component
{
    protected function getViewName(): string
    {
        return 'components.error';
    }

    protected function getViewData(): array
    {
        $defaultData = [
            'type' => 'input', // input | general | form
            'errors' => [],
            'name' => null,
            'message' => null,
            'showIcon' => true,
            'variant' => 'danger',
            'attributes' => [],
        ];

        if (!empty($this->data['message'])) {
            $this->data['errors'] = [$this->data['message']];
        }

        return array_merge($defaultData, $this->data);
    }
}