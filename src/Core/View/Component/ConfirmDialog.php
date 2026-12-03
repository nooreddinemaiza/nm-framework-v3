<?php
declare(strict_types=1);

namespace Core\View\Component;

class ConfirmDialog extends Component
{
    protected function getViewName(): string
    {
        return 'components.confirm-dialog';
    }

    protected function getViewData(): array
    {
        return array_merge([
            'title' => 'Confirmer',
            'message' => 'Êtes-vous sûr de vouloir effectuer cette action ?',
            'confirmLabel' => 'Confirmer',
            'cancelLabel' => 'Annuler',
            'confirmVariant' => 'danger',
            'open' => false,
            'attributes' => [],
        ], $this->data);
    }
}