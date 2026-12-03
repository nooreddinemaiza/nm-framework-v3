<?php

declare(strict_types=1);

namespace Core\View\Page\Type;

use Core\View\Page\AbstractPageType;
use Core\View\Page\Page;

/**
 * Touche « article » : titre, auteur, date, tags et corps de texte.
 */
final class ArticlePageType extends AbstractPageType
{
    public function name(): string
    {
        return 'article';
    }

    public function view(): string
    {
        return 'pages.article';
    }

    public function defaults(): array
    {
        return [
            'pageClass' => 'article',
            'author' => null,
            'date' => null,
            'tags' => [],
            'body' => '',
        ];
    }

    public function configure(Page $page): void
    {
        $data = $page->data();

        if ($page->title() === null && isset($data['headline']) && is_string($data['headline'])) {
            $page->title($data['headline']);
        }

        $page->style('css', '/article.css');
    }
}
