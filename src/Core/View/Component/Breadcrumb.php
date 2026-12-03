<?php
declare(strict_types=1);

namespace Core\View\Component;

class Breadcrumb extends Component
{
    protected function getViewName(): string
    {
        return 'components.breadcrumb';
    }

    protected function getViewData(): array
    {
        return array_merge([
            'items' => [],
            'separator' => '/',
            'home' => ['label' => 'Accueil', 'url' => '/'],
            'showHome' => true,
            'attributes' => [],
        ], $this->data);
    }
}