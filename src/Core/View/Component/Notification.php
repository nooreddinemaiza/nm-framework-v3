<?php
declare(strict_types=1);

namespace Core\View\Component;

class Notification extends Component
{
    protected function getViewName(): string
    {
        return 'components.notification';
    }

    protected function getViewData(): array
    {
        return array_merge([
            'variant' => 'info', // info | success | warning | danger
            'title' => '',
            'message' => '',
            'dismissible' => true,
            'autoDismiss' => null, // durée en millisecondes
            'position' => 'top-right', // top-left, top-right, bottom-left, bottom-right, top-center, bottom-center
            'icon' => null,
            'actions' => [],
            'attributes' => [],
        ], $this->data);
    }
}