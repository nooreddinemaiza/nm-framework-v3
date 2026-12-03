<?php

declare(strict_types=1);

namespace Core\View\Page;

use Closure;
use Core\View\Page\Type\SimplePageType;
use Core\View\ViewFactory;

/**
 * Point d'entrée du sous-système de pages : fabrique des Page à partir d'un
 * type enregistré et les rend via ViewFactory (layouts, meta, assets...).
 *
 *   $pages->render('article', ['title' => 'Salut', 'body' => '...']);
 *   $pages->make('landing', [...])->style('css/landing.css')->render();
 */
final class PageFactory
{
    public function __construct(
        private readonly ViewFactory $views,
        private readonly PageRegistry $registry = new PageRegistry(),
    ) {
    }

    public function registry(): PageRegistry
    {
        return $this->registry;
    }

    public function register(AbstractPageType $type): static
    {
        $this->registry->register($type);

        return $this;
    }

    /**
     * Déclare un type de page sans écrire de classe.
     *
     * @param array<string, mixed> $defaults
     */
    public function define(
        string $name,
        string $view,
        string $layout = 'public.layouts.base',
        array $defaults = [],
        ?Closure $configurator = null,
    ): static {
        return $this->register(new SimplePageType($name, $view, $layout, $defaults, $configurator));
    }

    public function has(string $type): bool
    {
        return $this->registry->has($type);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function make(string $type, array $data = []): Page
    {
        return new Page($this->views, $this->registry->get($type), $data);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function render(string $type, array $data = []): string
    {
        return $this->make($type, $data)->render();
    }

    /**
     * Page d'erreur prête à l'emploi (type "error" requis).
     *
     * @param array<string, mixed> $data
     */
    public function error(int $code, ?string $message = null, array $data = []): Page
    {
        return $this->make('error', [...$data, 'code' => $code, 'message' => $message]);
    }
}