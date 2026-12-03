<?php

declare(strict_types=1);

namespace Core\View\Component;

/**
 * Bouton générique. L'icône peut être fournie de 5 façons :
 *
 * 1) Nom d'une icône du composant Svg :
 *    <x-button variant="save" icon="save" />
 *    <x-button icon="download" label="Télécharger" />
 *
 * 2) Paramètres Svg sous forme de tableau (path perso, classes...) :
 *    <x-button :icon="['name' => 'add', 'class' => 'text-emerald-600']" />
 *    <x-button :icon="['path' => 'M12 4.5v15m7.5-7.5h-15']" />
 *
 * 3) Path SVG brut sous forme de chaîne :
 *    <x-button icon="M12 4.5v15m7.5-7.5h-15" />
 *
 * 4) Slot (le composant <x-svg> complet, ou n'importe quel HTML) :
 *    <x-button>
 *        <x-slot:icon><x-svg name="edit" size="sm" /></x-slot:icon>
 *    </x-button>
 *
 * 5) HTML brut déjà prêt (chaîne contenant une balise) : rendu tel quel.
 *
 * Sans 'icon', les variantes "métier" (save, delete, edit, add, ...) ont une
 * icône par défaut (VARIANT_ICONS). Pour la désactiver : :icon="false".
 *
 * Autres paramètres liés à l'icône :
 * - iconPosition : 'left' (défaut) | 'right'
 * - iconOnly     : bouton carré sans libellé (le libellé / title devient
 *                  l'aria-label)
 */
class Button extends Component
{
    use HasIcon;

    /** Icône par défaut selon la variante (nom d'icône du composant Svg). */
    private const VARIANT_ICONS = [
        'save' => 'save',
        'delete' => 'delete',
        'cancel' => 'close',
        'submit' => 'check',
        'login' => 'key',
        'logout' => 'logout',
        'edit' => 'edit',
        'confirm' => 'check-circle',
        'back' => 'arrow-left',
        'download' => 'download',
        'add' => 'add',
        'activate' => 'check-circle',
        'deactivate' => 'x-circle',
        'approve' => 'check',
        'reject' => 'close',
        'suspend' => 'warning',
        'restore' => 'reload',
        'duplicate' => 'copy',
        'export' => 'upload',
        'import' => 'download',
        'refresh' => 'reload',
        'warning' => 'warning',
        'permissions' => 'permissions',
        'list' => 'list',
        'view' => 'view',
    ];

    /** Taille du bouton → taille de l'icône. */
    private const ICON_SIZES = [
        'xs' => 'xs',
        'sm' => 'sm',
        'md' => 'sm',
        'lg' => 'md',
        'xl' => 'lg',
    ];

    protected function getViewName(): string
    {
        return 'components.button';
    }

    protected function getViewData(): array
    {
        $data = array_merge([
            'type' => 'button',
            'variant' => 'primary',
            'size' => 'md',
            'disabled' => false,
            'label' => 'Button',
            'attributes' => [],
            'iconPosition' => 'left',
            'iconOnly' => false,
        ], $this->data);

        // HTML final de l'icône (déjà rendu). Un slot <x-slot:icon>, s'il
        // existe, reste prioritaire côté vue via $hasSlot('icon').
        $data['iconHtml'] = $this->resolveIcon($data);

        return $data;
    }

    private function resolveIcon(array $data): string
    {
        $icon = $data['icon'] ?? null;

        // Named slots from compiled templates are passed as a list of Slot
        // objects, while manually supplied slots may be a single Slot.
        if (
            $icon instanceof Slot
            || (is_array($icon) && array_is_list($icon) && ($icon[0] ?? null) instanceof Slot)
        ) {
            return '';
        }

        if ($icon === false || $icon === 'none') {
            return '';
        }

        if ($icon === null || $icon === '') {
            $icon = self::VARIANT_ICONS[(string) ($data['variant'] ?? '')] ?? null;
            if ($icon === null) {
                return '';
            }
        }

        $size = self::ICON_SIZES[(string) ($data['size'] ?? 'md')] ?? 'sm';

        // Résolution commune (nom Svg, tableau, path, composant, HTML brut).
        return $this->renderIcon($icon, $size);
    }
}