<?php

declare(strict_types=1);

namespace Core\View\Page;

/**
 * Une « touche » de page : définit le layout, la vue, les données par
 * défaut et la configuration (meta, assets, statut HTTP) d'une famille de
 * pages (article, landing, erreur, statique...).
 */
interface PageType
{
    /** Nom unique du type, ex: "article". */
    public function name(): string;

    /** Nom (dot-notation) du layout à utiliser. */
    public function layout(): string;

    /** Nom (dot-notation) de la vue de contenu. */
    public function view(): string;

    /**
     * Données injectées par défaut dans la vue (écrasées par celles de la page).
     *
     * @return array<string, mixed>
     */
    public function defaults(): array;

    /**
     * Hook appelé juste avant le rendu : permet au type de compléter la
     * page (titre par défaut, assets, statut...) à partir de ses données.
     */
    public function configure(Page $page): void;
}
