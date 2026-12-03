<?php

declare(strict_types=1);

namespace Core\View\Page;

/**
 * Base pratique pour définir un type de page : il suffit de surcharger
 * name() et view(), et éventuellement layout(), defaults() et configure().
 */
abstract class AbstractPageType implements PageType
{
    public function layout(): string
    {
        return 'public.layouts.base';
    }

    public function defaults(): array
    {
        return [];
    }

    public function configure(Page $page): void {}
}
