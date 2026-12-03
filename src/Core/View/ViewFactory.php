<?php

declare(strict_types=1);

namespace Core\View;

use Core\Http\Request;
use Core\Support\Asset\AssetManager as AssetAssetManager;
use Core\View\Asset\AssetManager;
use Core\View\Component\ComponentRegistry;
use Core\View\Layout\LayoutManager;
use Core\View\Meta\MetaManager;
use Core\View\Partial\PartialRegistry;
use Core\View\Stack\StackManager;

final class ViewFactory
{
    /** @var array<string, mixed> */
    private array $shared = [];

    /** @var list<ViewEngineInterface> */
    private array $engines;

    private ComponentRegistry $components;
    private LayoutManager $layouts;
    private PartialRegistry $partials;
    private MetaManager $meta;
    private AssetManager $assets;
    private StackManager $stacks;

    public function __construct(
        private readonly ViewFinder $finder,
        private readonly AssetAssetManager $assetsManager,
        private readonly Request $request,
        ViewEngineInterface ...$engines
    ) {
        $this->engines = $engines;
        $this->components = new ComponentRegistry($this);
        $this->layouts = new LayoutManager($this);
        $this->partials = new PartialRegistry($this);
        $this->meta = new MetaManager();
        $this->assets = new AssetManager($this->assetsManager, $this->request);
        $this->stacks = new StackManager();
        foreach ($this->engines as $engine) {
            if ($engine instanceof SupportsIncludes) {
                $engine->setIncludeRenderer(fn(string $name, array $data): string => $this->renderView($name, $data));
                $engine->setViewFactory($this);
            }

            // Le layout reste spécifique à TemplateEngine : lui seul sait
            // finaliser le rendu d'un @layout/@extends (voir sa méthode
            // render()). PhpEngine, moteur "PHP brut", n'a pas cette
            // logique.
            if ($engine instanceof TemplateEngine) {
                $engine->setLayoutManager($this->layouts);
            }

            if ($engine instanceof SupportsPageState) {
                $engine->setMetaManager($this->meta);
                $engine->setAssetManager($this->assets);
                $engine->setStackManager($this->stacks);
            }
        }
    }
    public function finder(): ViewFinder
    {
        return  $this->finder;
    }
    public function share(string $key, mixed $value): void
    {
        $this->shared[$key] = $value;
    }

    /**
     * @return array<string, mixed>
     */
    public function getShared(): array
    {
        return $this->shared;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function make(string $name, array $data = []): View
    {
        return new View($this, $name, $data);
    }

    public function exists(string $name): bool
    {
        return $this->finder->exists($name);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function render(string $name, array $data = []): string
    {
        return $this->renderView($name, $data);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function renderView(string $name, array $data): string
    {
        $path = $this->finder->find($name);
        $engine = $this->resolveEngine($path);

        // Ajouter les données partagées et le layout courant
        $renderData = array_merge($this->shared, $data);

        return $engine->render($path, $renderData);
    }

    private function resolveEngine(string $path): ViewEngineInterface
    {
        foreach ($this->engines as $engine) {
            if ($engine->canRender($path)) {
                return $engine;
            }
        }

        throw new ViewException("Aucun moteur de vue ne sait rendre le fichier [{$path}].");
    }

    public function components(): ComponentRegistry
    {
        return $this->components;
    }

    public function layouts(): LayoutManager
    {
        return $this->layouts;
    }

    public function partials(): PartialRegistry
    {
        return $this->partials;
    }

    /**
     * Gestionnaire de méta-données de page (titre, <meta>, <link>), partagé
     * par toutes les vues/layouts/composants rendus au cours de la requête.
     */
    public function meta(): MetaManager
    {
        return $this->meta;
    }
    /**
     * Gestionnaire d'assets CSS/JS de page, partagé par toutes les
     * vues/layouts/composants rendus au cours de la requête.
     */
    public function assets(): AssetManager
    {
        return $this->assets;
    }

    /**
     * Piles nommées @push/@stack, partagées par toutes les
     * vues/layouts/composants rendus au cours de la requête.
     */
    public function stacks(): StackManager
    {
        return $this->stacks;
    }

    /**
     * Crée un composant
     */
    public function component(string $name, array $data = []): string
    {
        return $this->components->render($name, $data);
    }

    /**
     * Crée une partie
     */
    public function partial(string $name, array $data = []): Partial\Partial
    {
        return $this->partials->make($name, $data);
    }

    /**
     * Rend une vue avec un layout
     */
    public function renderWithLayout(string $layout, string $view, array $data = []): string
    {
        $this->layouts()->use($layout);
        return $this->layouts()->renderWithLayout($view, $data);
    }
}
