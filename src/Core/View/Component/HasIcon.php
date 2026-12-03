<?php

declare(strict_types=1);

namespace Core\View\Component;

/**
 * Résolution d'icône partagée (Button, Tabs, ...).
 *
 * Accepte une icône sous 5 formes :
 *  - nom d'icône du composant Svg          : 'save'
 *  - tableau de paramètres Svg             : ['name' => 'add', 'class' => '...']
 *  - path SVG brut                         : 'M12 4.5v15m7.5-7.5h-15'
 *  - composant déjà instancié              : new Svg($factory, [...])
 *  - HTML brut (chaîne contenant une balise): rendu tel quel
 *
 * null, '', false et 'none' → pas d'icône.
 *
 * Le composant utilisateur doit exposer $this->factory (cf. Component).
 */
trait HasIcon
{
    protected function renderIcon(mixed $icon, string $size = 'sm'): string
    {
        if ($icon === null || $icon === '' || $icon === false || $icon === 'none') {
            return '';
        }

        // Un composant déjà instancié.
        if ($icon instanceof Component) {
            return $icon->render();
        }

        // Paramètres Svg. La taille choisie par l'appelant gagne.
        if (is_array($icon)) {
            return $this->renderSvg($icon + ['size' => $size]);
        }

        $icon = (string) $icon;

        // HTML brut (ex: un <svg> écrit à la main).
        if (str_contains($icon, '<')) {
            return $icon;
        }

        if (Svg::has($icon)) {
            return $this->renderSvg(['name' => $icon, 'size' => $size]);
        }

        // Chaîne qui ressemble à un path SVG plutôt qu'à un nom d'icône.
        if (preg_match('/^[MmLlHhVvCcSsQqTtAaZz][\s\d.,\-]/', $icon) === 1) {
            return $this->renderSvg(['path' => $icon, 'size' => $size]);
        }

        // Nom inconnu : Svg affiche son icône de repli, la faute de frappe
        // reste visible plutôt que silencieuse.
        return $this->renderSvg(['name' => $icon, 'size' => $size]);
    }

    private function renderSvg(array $params): string
    {
        return (new Svg($this->factory, $params))->render();
    }
}