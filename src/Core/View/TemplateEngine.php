<?php

declare(strict_types=1);

namespace Core\View;

use Closure;
use Countable;
use Throwable;
use Core\View\Meta\MetaManager;
use Core\View\Asset\AssetManager;
use Core\View\Stack\StackManager;
use Core\View\Component\Component;
use Core\View\Layout\LayoutManager;

final class TemplateEngine implements ViewEngineInterface, SupportsPageState, SupportsIncludes
{
    private ?Closure $includeRenderer = null;
    private ?LayoutManager $layoutManager = null;
    private ?ViewFactory $factory = null;
    private ?MetaManager $metaManager = null;
    private ?AssetManager $assetManager = null;
    private ?StackManager $stackManager = null;

    public function __construct(private readonly TemplateCompiler $compiler) {}

    /**
     * Définit le gestionnaire de layout
     */
    public function setLayoutManager(LayoutManager $layoutManager): void
    {
        $this->layoutManager = $layoutManager;
    }

    /**
     * Définit la fabrique de vues
     */
    public function setViewFactory(ViewFactory $factory): void
    {
        $this->factory = $factory;
    }

    /**
     * Récupère le gestionnaire de layout
     */
    protected function getLayoutManager(): LayoutManager
    {
        if ($this->layoutManager === null) {
            throw new ViewException("LayoutManager non configuré dans TemplateEngine.");
        }
        return $this->layoutManager;
    }

    /**
     * Récupère la fabrique de vues
     */
    protected function getViewFactory(): ViewFactory
    {
        if ($this->factory === null) {
            throw new ViewException("ViewFactory non configurée dans TemplateEngine.");
        }
        return $this->factory;
    }

    /**
     * Branché par ViewFactory pour permettre à @include('nom.de.vue') de résoudre
     * un nom en dot-notation
     */
    public function setIncludeRenderer(Closure $renderer): void
    {
        $this->includeRenderer = $renderer;
    }

    public function setMetaManager(MetaManager $meta): void
    {
        $this->metaManager = $meta;
    }

    public function setAssetManager(AssetManager $assets): void
    {
        $this->assetManager = $assets;
    }

    public function setStackManager(StackManager $stacks): void
    {
        $this->stackManager = $stacks;
    }

    /**
     * Récupère le gestionnaire de méta-données (titre, <meta>, <link>).
     * Utilisé par les directives @title/@meta/@og/@metaTags compilées.
     */
    protected function getMetaManager(): MetaManager
    {
        if ($this->metaManager === null) {
            throw new ViewException("MetaManager non configuré dans TemplateEngine.");
        }
        return $this->metaManager;
    }

    /**
     * Récupère le gestionnaire d'assets (CSS/JS). Utilisé par les
     * directives @style/@script/@styles/@scripts compilées.
     */
    protected function getAssetManager(): AssetManager
    {
        if ($this->assetManager === null) {
            throw new ViewException("AssetManager non configuré dans TemplateEngine.");
        }
        return $this->assetManager;
    }

    /**
     * Récupère le gestionnaire de piles nommées. Utilisé par les directives
     * @push/@endpush/@stack compilées.
     */
    protected function getStackManager(): StackManager
    {
        if ($this->stackManager === null) {
            throw new ViewException("StackManager non configuré dans TemplateEngine.");
        }
        return $this->stackManager;
    }

    public function canRender(string $path): bool
    {
        return str_ends_with($path, '.view.php');
    }

    /**
     * @param array<string, mixed> $data
     */
    public function render(string $path, array $data = []): string
    {
        $compiledPath = $this->compiler->compile($path);

        // Un layout est-il déjà actif AVANT ce rendu ? C'est le cas quand ce
        // render() est appelé depuis un rendu englobant qui a lui-même déjà
        // activé un layout : soit ViewFactory::renderWithLayout(), soit une
        // vue parente qui a déjà exécuté @layout/@extends. Dans ce cas ce
        // rendu-ci (include, composant, section...) n'est pas responsable de
        // finaliser le layout — seul celui qui l'a activé l'est.
        $renderData = array_merge($data, $this->shared ?? []);
        $layoutWasAlreadyActive = $this->layoutManager !== null
            && $this->layoutManager->getCurrent() !== null;

        if ($layoutWasAlreadyActive) {
            $data['__layout'] = $this->layoutManager->getCurrent();
        }

        $output = $this->requireCompiled($compiledPath, $data);

        if ($layoutWasAlreadyActive || $this->layoutManager === null) {
            return $output;
        }

        // BUGFIX : la vue qu'on vient de require() a peut-être activé un
        // layout elle-même via @layout(...) / @extends(...) (aucun layout
        // n'était actif avant, et il y en a un maintenant). Avant ce correctif,
        // ce cas ne rendait JAMAIS le template du layout : le contenu capturé
        // par @section était perdu et render() renvoyait une chaîne vide.
        // C'est ce rendu-ci qui est responsable de produire la sortie finale
        // en rendant effectivement le layout.
        $layout = $this->layoutManager->getCurrent();
        try {
            // Si la vue n'a pas explicitement défini @section('content'),
            // on utilise la sortie "libre" (tout ce qui a été écrit hors
            // d'une section) comme contenu par défaut.

            if ($layout !== null) {
                if (!$layout->hasContent('content') && trim($output) !== '') {
                    $layout->section('content', $output);
                }
                return $layout->render($renderData); // pass merged data
            }
        } finally {
            $this->layoutManager->clearCurrent();
        }

        return $output;
    }

    protected function e(mixed $value): string
    {
        return Escaper::escape($value);
    }

    /**
     * Rend un composant
     */
    protected function renderComponent(string $name, array $data): string
    {
        if ($this->factory === null) {
            return '';
        }
        return $this->factory->components()->render($name, $data);
    }

    /**
     * Rend un composant avec contenu
     */
    protected function renderComponentWithContent(string $name, array $data, string $content): string
    {
        $data['slot'] = $content;
        return $this->renderComponent($name, $data);
    }

    /**
     * Rend une inclusion
     */
    protected function renderInclude(string $name, array $data): string
    {
        if ($this->includeRenderer === null) {
            throw new ViewException("@include('{$name}') utilisé sans résolveur d'inclusion configuré.");
        }

        unset($data['__path'], $data['__data']);

        return ($this->includeRenderer)($name, $data);
    }

    /**
     * Compilé depuis @each('vue', $items, 'variable' [, 'vueVide']).
     *
     * Rend 'vue' une fois par élément de $items, en lui passant l'élément
     * sous le nom $var et sa clé sous 'key'. Si $items est vide et qu'une
     * $empty est fournie, rend cette vue vide à la place (utile pour un
     * message "aucun résultat" sans @if séparé dans le template appelant).
     *
     * @param iterable<mixed, mixed> $items
     */
    protected function renderEach(string $view, iterable $items, string $var, ?string $empty = null): string
    {
        $output = '';
        $count = 0;

        foreach ($items as $key => $item) {
            $count++;
            $output .= $this->renderInclude($view, [$var => $item, 'key' => $key]);
        }

        if ($count === 0 && $empty !== null) {
            return $this->renderInclude($empty, []);
        }

        return $output;
    }

    /**
     * Alias de json_encode
     * Compilé depuis@json(mixed \$value, int \$flags, int \$depth).
     * 
     * @param mixed $value
     * @param int $flags
     * @param int $depth
     */
    protected function renderJson(mixed $value, int $flags = 0, int $depth = 512): string
    {
        // return \Core\Support\Json::encode($value);
                return $this->e(json_encode($value, $flags, $depth));

    }

    /**
     * Empile une nouvelle entrée de boucle au démarrage d'un @foreach
     * compilé. L'entrée démarre à index=-1/iteration=0 ; c'est stepLoop()
     * qui produit la première itération réelle (index=0/iteration=1), pour
     * que push et step suivent la même logique d'incrémentation.
     */
    protected function pushLoop(mixed $items, array &$stack): void
    {
        $count = is_array($items) || $items instanceof Countable ? count($items) : null;
        $parent = $stack === [] ? null : end($stack);

        $stack[] = new Loop(
            index: -1,
            iteration: 0,
            count: $count,
            first: false,
            last: false,
            depth: count($stack) + 1,
            parent: $parent instanceof Loop ? $parent : null,
        );
    }

    /**
     * Appelée à chaque itération d'un @foreach compilé ; renvoie la nouvelle
     * valeur de $loop pour cette itération.
     *
     * @param array<int, Loop> $stack
     */
    protected function stepLoop(array &$stack): Loop
    {
        $current = array_pop($stack);
        $iteration = $current->iteration + 1;
        $count = $current->count;

        $loop = new Loop(
            index: $current->index + 1,
            iteration: $iteration,
            count: $count,
            first: $iteration === 1,
            last: $count !== null && $iteration >= $count,
            depth: $current->depth,
            parent: $current->parent,
        );

        $stack[] = $loop;

        return $loop;
    }

    /**
     * Dépile l'entrée de boucle à la fin d'un @foreach compilé.
     *
     * @param array<int, Loop> $stack
     */
    protected function popLoop(array &$stack): void
    {
        array_pop($stack);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function requireCompiled(string $compiledPath, array $data): string
    {
        $renderer = Closure::bind(
            function (string $__path, array $__data): void {
                extract($__data, EXTR_SKIP);
                require $__path;
            },
            $this,
            static::class,
        );

        ob_start();

        try {
            $renderer($compiledPath, $data);
        } catch (Throwable $e) {
            ob_end_clean();
            throw $e;
        }

        return ob_get_clean();
    }
    /**
     * Instancie un composant SANS le rendre, pour permettre un usage "builder"
     * fluide depuis un bloc PHP brut d'un template (ex: startTab()/endTab()
     * avant un render() explicite plus loin dans la vue).
     *
     * À ne pas confondre avec renderComponent(), qui rend immédiatement et
     * renvoie une chaîne — utilisé par les tags <x-foo /> compilés.
     */
    protected function component(string $name, array $data = []): Component
    {
        return $this->getViewFactory()->components()->make($name, $data);
    }
}
