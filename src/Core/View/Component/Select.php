<?php

declare(strict_types=1);

namespace Core\View\Component;

/**
 * Select avec options flexibles — 'options' accepte, et peut combiner :
 *
 * 1) Slots répétés (comportement d'origine) :
 *    <x-select name="role">
 *        <x-slot:options value="member" label="Membre" />
 *        <x-slot:options value="admin" label="Admin" :disabled="true" />
 *    </x-select>
 *
 * 2) Tableau associatif clé => libellé — le cas qui ne fonctionnait pas :
 *    <x-select name="role" :options="[
 *        'member'    => 'Membre',
 *        'moderator' => 'Modérateur',
 *        'admin'     => 'Admin',
 *    ]" />
 *
 * 3) Liste d'entrées détaillées (valeur/libellé/désactivé explicites) :
 *    <x-select name="role" :options="[
 *        ['value' => 'member', 'label' => 'Membre'],
 *        ['value' => 'admin',  'label' => 'Admin', 'disabled' => true],
 *    ]" />
 *
 * 4) Liste de chaînes simples — value === label :
 *    <x-select name="color" :options="['Rouge', 'Vert', 'Bleu']" />
 *
 * Les quatre formes peuvent être mélangées : des <x-slot:options> et une
 * prop 'options' sur le même <x-select> s'additionnent, slots en dernier.
 */
class Select extends Component
{
    protected function getViewName(): string
    {
        return 'components.select';
    }

    protected function getViewData(): array
    {
        $data = array_merge([
            'name' => '',
            'id' => null,
            'label' => '',
            'placeholder' => '',
            'options' => [],
            'optionValue' => 'value',     // clé à utiliser comme value
            'optionLabel' => 'label',     // clé à utiliser comme libellé
            'optionDisabled' => 'disabled',
            'selected' => null,
            'defaultOption' => null,
            'required' => false,
            'disabled' => false,
            'error' => '',
            'class' => '',
            'parent_class' => '',
            'xModel' => null,
            'attributes' => [],
        ], $this->data);

        $data['options'] = $this->normalizeOptions(
            $data['options'],
            (string) $data['optionValue'],
            (string) $data['optionLabel'],
            (string) $data['optionDisabled'],
        );

        return $data;
    }

    /**
     * @return list<array{value: string, label: string, disabled: bool, selected: bool}>
     */
    private function normalizeOptions(mixed $options, string $vKey, string $lKey, string $dKey): array
    {
        $normalized = [];

        if (is_iterable($options)) {
            foreach ($options as $key => $option) {
                $normalized[] = $this->normalizeOption($key, $option, $vKey, $lKey, $dKey);
            }
        }

        foreach ($this->getSlots('options') as $slot) {
            $normalized[] = $this->fromSlot($slot);
        }

        return $normalized;
    }

    private function normalizeOption(mixed $key, mixed $option, string $vKey, string $lKey, string $dKey): array
    {
        if ($option instanceof Slot) {
            return $this->fromSlot($option);
        }

        if (is_array($option) || is_object($option)) {
            $entry = (is_object($option) && method_exists($option, 'toArray'))
                ? $option->toArray()
                : (array) $option;

            // 1) clés configurées, 2) clés standard value/label
            $value = $entry[$vKey] ?? $entry['value'] ?? null;
            $label = $entry[$lKey] ?? $entry['label'] ?? null;

            if ($value === null && $label === null) {
                // 3) Aucune clé reconnue : on devine à partir des valeurs scalaires.
                $scalars = array_values(array_filter($entry, 'is_scalar'));

                if (is_string($key)) {
                    // clé du tableau = value, première valeur = libellé
                    $value = $key;
                    $label = $scalars[0] ?? $key;
                } else {
                    $value = $scalars[0] ?? '';
                    $label = $scalars[1] ?? $value;
                }
            } else {
                $value ??= is_string($key) ? $key : $label;
                $label ??= $value;
            }

            return [
                'value' => (string) $value,
                'label' => (string) $label,
                'disabled' => (bool) ($entry[$dKey] ?? $entry['disabled'] ?? false),
                'selected' => (bool) ($entry['selected'] ?? false),
            ];
        }

        if (is_string($key)) {
            return ['value' => $key, 'label' => (string) $option, 'disabled' => false, 'selected' => false];
        }

        return ['value' => (string) $option, 'label' => (string) $option, 'disabled' => false, 'selected' => false];
    }
    private function fromSlot(Slot $slot): array
    {
        $attributes = $slot->attributes;
        $value = $attributes['value'] ?? ($slot->isEmpty() ? '' : $slot->content);
        $label = $attributes['label'] ?? (!$slot->isEmpty() ? $slot->content : $value);

        return [
            'value' => (string) $value,
            'label' => (string) $label,
            'disabled' => (bool) ($attributes['disabled'] ?? false),
        ];
    }
}