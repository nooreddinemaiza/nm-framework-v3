<?php

declare(strict_types=1);

namespace Core\View\Page\Type;

use Core\View\Page\AbstractPageType;
use Core\View\Page\Page;

/**
 * Touche « statique » : page de contenu simple (CGU, à propos, mentions...).
 */
final class StaticPageType extends AbstractPageType
{
    public function name(): string
    {
        return 'static';
    }

    public function view(): string
    {
        return 'pages.static';
    }

    public function defaults(): array
    {
        return [
            'pageClass' => 'static',
            'heading' => null,
            'content' => '',
        ];
    }

    public function configure(Page $page): void
    {
        $data = $page->data();

        if ($page->title() === null && isset($data['heading']) && is_string($data['heading'])) {
            $page->title($data['heading']);
        }
    }
}
