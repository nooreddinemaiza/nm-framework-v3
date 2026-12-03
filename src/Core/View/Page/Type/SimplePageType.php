<?php

declare(strict_types=1);

namespace Core\View\Page\Type;

use Closure;
use Core\View\Page\AbstractPageType;
use Core\View\Page\Page;

/**
 * Type de page défini à la volée (sans classe dédiée) :
 * $pages->define('cgu', 'pages.cgu', defaults: ['title' => 'CGU']).
 */
final class SimplePageType extends AbstractPageType
{
    /**
     * @param array<string, mixed> $defaults
     */
    public function __construct(
        private readonly string $name,
        private readonly string $view,
        private readonly string $layout = 'public.layouts.base',
        private readonly array $defaults = [],
        private readonly ?Closure $configurator = null,
    ) {}

    public function name(): string
    {
        return $this->name;
    }

    public function view(): string
    {
        return $this->view;
    }

    public function layout(): string
    {
        return $this->layout;
    }

    public function defaults(): array
    {
        return $this->defaults;
    }

    public function configure(Page $page): void
    {
        if ($this->configurator !== null) {
            ($this->configurator)($page);
        }
    }
}
