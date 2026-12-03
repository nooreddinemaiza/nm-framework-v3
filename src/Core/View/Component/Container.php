<?php
declare(strict_types=1);

namespace Core\View\Component;

class Container extends Component
{
    protected function getViewName(): string
    {
        return 'components.container';
    }

    protected function getViewData(): array
    {
        return array_merge([
            'fluid' => false,
            'size' => 'xl',
            'attributes' => [],

            // En-tête repliable (déjà existant)
            'reduiceable' => false,
            'title' => null,
            'open' => false,

            // Scroll interne : passe le contenu en overflow-y-auto avec une
            // hauteur maximale donnée (ex: '400px', '60vh', '24rem'...).
            // Si scrollable=false, maxHeight est ignoré.
            'scrollable' => false,
            'maxHeight' => null,

            // Affiche un léger dégradé en haut/bas de la zone scrollable
            // tant qu'il reste du contenu caché dans cette direction, pour
            // signaler visuellement qu'on peut encore défiler.
            'scrollShadow' => true,

            // Affiche un petit bouton "remonter en haut" quand on a scrollé.
            'scrollToTopButton' => false,

            // Fige l'en-tête (titre + toggle) en haut de la zone scrollable
            // quand reduiceable=true. Utile pour les longues listes.
            'stickyHeader' => false,

            // Fige le footer en bas (si un slot "footer" est fourni).
            'stickyFooter' => false,

            // Confort visuel.
            'bordered' => false,
            'padded' => true,
            'radius' => null,
        ], $this->data);
    }
}