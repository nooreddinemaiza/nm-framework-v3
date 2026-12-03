<?php

declare(strict_types=1);

namespace Core\View;

use Closure;
use Throwable;
use Core\View\Asset\AssetManager;
use Core\View\Meta\MetaManager;
use Core\View\Stack\StackManager;

final class PhpEngine implements ViewEngineInterface, SupportsPageState, SupportsIncludes
{
    private ?Closure $includeRenderer = null;
    private ?ViewFactory $factory = null;
    private ?MetaManager $metaManager = null;
    private ?AssetManager $assetManager = null;
    private ?StackManager $stackManager = null;

    public function canRender(string $path): bool
    {
        return str_ends_with($path, '.phtml');
    }

    /**
     * @param array<string, mixed> $data
     */
    public function render(string $path, array $data = []): string
    {
        if (!is_file($path)) {
            throw new ViewException("Le fichier de vue [{$path}] est introuvable.");
        }

        return $this->requireFile($path, $data);
    }

    /**
     * Branché par ViewFactory pour permettre à $this->renderInclude('nom')
     * de résoudre un nom en dot-notation depuis un template .phtml.
     */
    public function setIncludeRenderer(Closure $renderer): void
    {
        $this->includeRenderer = $renderer;
    }

    public function setViewFactory(ViewFactory $factory): void
    {
        $this->factory = $factory;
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
     * Disponible dans les templates via $this->e($valeur) pour échapper une sortie.
     */
    protected function e(mixed $value): string
    {
        return Escaper::escape($value);
    }

    protected function getMetaManager(): MetaManager
    {
        if ($this->metaManager === null) {
            throw new ViewException("MetaManager non configuré dans PhpEngine.");
        }
        return $this->metaManager;
    }

    protected function getAssetManager(): AssetManager
    {
        if ($this->assetManager === null) {
            throw new ViewException("AssetManager non configuré dans PhpEngine.");
        }
        return $this->assetManager;
    }

    protected function getStackManager(): StackManager
    {
        if ($this->stackManager === null) {
            throw new ViewException("StackManager non configuré dans PhpEngine.");
        }
        return $this->stackManager;
    }

    /**
     * Rend un composant : $this->renderComponent('alert', ['message' => ...])
     */
    protected function renderComponent(string $name, array $data): string
    {
        if ($this->factory === null) {
            return '';
        }
        return $this->factory->components()->render($name, $data);
    }

    protected function renderComponentWithContent(string $name, array $data, string $content): string
    {
        $data['slot'] = $content;
        return $this->renderComponent($name, $data);
    }

    /**
     * Rend une inclusion : $this->renderInclude('partials.header', [...])
     */
    protected function renderInclude(string $name, array $data): string
    {
        if ($this->includeRenderer === null) {
            throw new ViewException("renderInclude('{$name}') utilisé sans résolveur d'inclusion configuré.");
        }

        foreach (array_keys($data) as $key) {
            if (str_starts_with($key, '__')) {
                unset($data[$key]);
            }
        }

        return ($this->includeRenderer)($name, $data);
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
        return \Core\Support\Json::encode($value, $flags, $depth);
        return html_entity_decode(json_encode($value, $flags, $depth));
    }

    /**
     * Équivalent de @each pour les templates .phtml : rend 'vue' une fois
     * par élément de $items (variable $var + 'key' passées à la vue), ou
     * $empty si $items est vide.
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
     * Aide à obtenir les mêmes métadonnées $loop que dans les templates
     * .view.php, mais pour une boucle PHP native écrite à la main dans un
     * .phtml : foreach ($this->withLoop($items) as [$loop, $item]) { ... }
     *
     * @param iterable<mixed, mixed> $items
     * @return \Generator<int, array{0: Loop, 1: mixed}>
     */
    protected function withLoop(iterable $items, ?Loop $parent = null): \Generator
    {
        $count = is_array($items) || $items instanceof \Countable ? count($items) : null;
        $iteration = 0;

        foreach ($items as $item) {
            $iteration++;
            $loop = new Loop(
                index: $iteration - 1,
                iteration: $iteration,
                count: $count,
                first: $iteration === 1,
                last: $count !== null && $iteration >= $count,
                depth: $parent !== null ? $parent->depth + 1 : 1,
                parent: $parent,
            );

            yield [$loop, $item];
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    private function requireFile(string $path, array $data): string
    {
        // Lié à $this pour que le template puisse appeler $this->e(...) ; les noms de
        // paramètres préfixés par "__" réduisent le risque de collision avec les
        // variables extraites du tableau $data.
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
            $renderer($path, $data);
        } catch (Throwable $e) {
            ob_end_clean();

            throw $e;
        }

        return ob_get_clean();
    }
}
