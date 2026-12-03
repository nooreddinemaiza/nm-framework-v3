<?php

declare(strict_types=1);

namespace Core\View\Component;

class Form extends Component
{
    protected function getViewName(): string
    {
        return 'components.form';
    }

    protected function getViewData(): array
    {
        $defaultData = [
            'method' => 'POST',
            'action' => '',
            'enctype' => 'application/x-www-form-urlencoded',
            'id' => uniqid('form_'),
            'attributes' => [],
            'class' => '',
        ];

        if (isset($this->data['method']) && strtoupper($this->data['method']) === 'GET') {
            $defaultData['csrf'] = false;
        }

        return array_merge($defaultData, $this->data, [
            // Contenu du <form> : <x-slot:components> explicite en priorité
            // (usage observé), repli sur le slot par défaut sinon.
            'content' => $this->hasSlot('components')
                ? $this->getSlot('components')
                : $this->getSlot(),
        ]);
    }
}