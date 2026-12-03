<?php

declare(strict_types=1);

namespace Core\View\Page\Type;

use Core\View\Page\AbstractPageType;
use Core\View\Page\Page;

/**
 * Touche « landing » : héros, liste d'atouts et appel à l'action.
 */
final class LandingPageType extends AbstractPageType
{
    public function name(): string
    {
        return 'landing';
    }

    public function view(): string
    {
        return 'pages.landing';
    }

    public function defaults(): array
    {
        return [
            'pageClass' => 'landing',
            'headline' => '',
            'subtitle' => '',
            'features' => [],
            'cta' => null,
        ];
    }

    public function configure(Page $page): void
    {
        $data = $page->data();

        if ($page->title() === null && isset($data['headline']) && is_string($data['headline'])) {
            $page->title($data['headline']);
        }

        $page->style('css', '/landing.css');
    }
}
