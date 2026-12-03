<?php
declare(strict_types=1);

namespace Core\View\Component;

class Modal extends Component
{
    protected function getViewName(): string
    {
        return 'components.modal';
    }

    protected function getViewData(): array
    {

        return array_merge([
            'id' => 'modal',
            'xData' => '',
            'title' => '',
            'size' => 'md',
            'closable' => true,
            'attributes' => [],
        ], $this->data, [
            // Contenu principal : <x-modal>...</x-modal> sans wrapper (slot
            // par défaut), avec repli sur la prop 'content' si fournie
            // directement (usage impératif ou attribut statique).
            'content' => $this->hasSlot() ? $this->getSlot() : ($this->data['content'] ?? ''),
            // Pied de modale : <x-slot:footer>...</x-slot:footer> explicite,
            // nommé distinctement pour ne pas entrer en collision avec le
            // contenu principal.
            'footer' => $this->hasSlot('footer') ? $this->getSlot('footer') : ($this->data['footer'] ?? null),
        ]);
    }
}