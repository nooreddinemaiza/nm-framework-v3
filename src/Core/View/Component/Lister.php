<?php
declare(strict_types=1);

namespace Core\View\Component;

class Lister extends Component
{
    protected function getViewName(): string
    {
        return 'components.list';
    }

    protected function getViewData(): array
    {
        $items = $this->data['items'] ?? [];

        // Si aucun 'items' explicite n'est passé en attribut/prop, extraire
        // les éléments depuis les <x-slot:components> répétés.
        if (empty($items)) {
            $items = array_map(
                static fn(Slot $slot): string => $slot->content,
                $this->getSlots('components')
            );
        }

        return array_merge([
            'items' => $items,
            'ordered' => false,
            'type' => 'none',
            'variant' => 'default',
            'attributes' => [],
            'emptyMessage' => 'Aucun élément',
        ], $this->data, [
            'items' => $items,
        ]);
    }
}