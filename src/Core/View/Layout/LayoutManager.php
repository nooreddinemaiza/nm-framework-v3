<?php
declare(strict_types=1);

namespace Core\View\Layout;

use Core\View\ViewFactory;

final class LayoutManager
{
    private ?Layout $currentLayout = null;
    /** @var array<string, mixed> */
    private array $sharedData = [];

    public function __construct(private readonly ViewFactory $factory)
    {
    }

    /**
     * Crée une nouvelle instance de layout.
     *
     * BUGFIX : les instances de Layout ne sont PLUS mises en cache par nom.
     * Un Layout porte un état mutable (sections capturées) propre à UN seul
     * rendu. Le mettre en cache et le réutiliser entre deux rendus
     * différents faisait fuiter les sections de l'un vers l'autre (ex : la
     * page A définit @section('sidebar') mais pas la page B → la page B
     * affichait quand même l'ancienne sidebar de la page A, car les deux
     * partageaient le même objet Layout('app')).
     */
    public function get(string $name): Layout
    {
        return new Layout($this->factory, $name);
    }

    /**
     * Démarre un nouveau layout (toujours une instance fraîche) pour la vue
     * courante.
     */
    public function use(string $name): Layout
    {
        $this->currentLayout = $this->get($name);
        return $this->currentLayout;
    }

    /**
     * Récupère le layout courant
     */
    public function getCurrent(): ?Layout
    {
        return $this->currentLayout;
    }

    /**
     * Vérifie si un layout est actif
     */
    public function hasLayout(): bool
    {
        return $this->currentLayout !== null;
    }

    /**
     * BUGFIX : réinitialise le layout courant.
     *
     * À appeler une fois qu'un rendu de haut niveau (une page complète) est
     * terminé, pour ne pas laisser le layout actif "fuiter" vers un rendu
     * ultérieur sans rapport (plusieurs vues indépendantes rendues dans la
     * même requête, un script CLI qui boucle sur plusieurs pages, etc.).
     */
    public function clearCurrent(): void
    {
        $this->currentLayout = null;
    }

    /**
     * Rend une vue dans le layout courant
     */
    public function renderWithLayout(string $view, array $data = []): string
    {
        if ($this->currentLayout === null) {
            return $this->factory->render($view, $data);
        }

        $layout = $this->currentLayout;

        try {
            // Préparer les données avec les données partagées
            $viewData = array_merge($this->sharedData, $data);

            // Rendre la vue dans le layout
            $content = $this->factory->render($view, $viewData);

            // Ne pas écraser une section 'content' déjà définie explicitement
            // par la vue via @section('content') ... @endsection.
            if (!$layout->hasContent('content')) {
                $layout->section('content', $content);
            }

            // Ajouter le layout aux données
            $layoutData = array_merge($viewData, ['layout' => $layout]);

            // Rendre le layout complet
            return $layout->render($layoutData);
        } finally {
        }
    }

    /**
     * Partager des données avec tous les layouts
     */
    public function share(string $key, mixed $value): void
    {
        $this->sharedData[$key] = $value;
    }

    /**
     * @return array<string, mixed>
     */
    public function getSharedData(): array
    {
        return $this->sharedData;
    }
}