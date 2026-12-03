<?php

declare(strict_types=1);

namespace Core\View\Component;

use Core\View\ViewFactory;

class Card extends Component
{
    protected function getViewName(): string
    {
        return 'components.card';
    }

    public function __construct(ViewFactory $factory, array $data = [])
    {
        parent::__construct($factory, array_merge([
            'class' => '',
            'title' => '',
            'subtitle' => '',
            'content' => '',
            'xData' => '',
            'store' => '',
            'header' => null,
            'body' => null,
            'footer' => null,
        ], $data));
    }

    protected function getViewData(): array
    {
        return array_merge([
            'title' => '',
            'subtitle' => '',
            'header' => null,
            'body' => null,
            'footer' => null,
            'headerAction' => null,
            'class' => '',
        ], $this->data, [
            // Contenu direct entre les balises (vu dans votre template :
            // <x-card>...<form>...</form>...</x-card> sans wrapper), avec
            // repli sur la prop 'content' si fournie directement.
            'content' => $this->hasSlot() ? $this->getSlot() : ($this->data['content'] ?? ''),
        ]);
    }

    public function title(string $title): static
    {
        $this->data['title'] = $title;
        return $this;
    }

    public function content(string $content): static
    {
        $this->data['content'] = $content;
        return $this;
    }

    public function body(string $body): static
    {
        $this->data['body'] = $body;
        return $this;
    }

    public function header(string $header): static
    {
        $this->data['header'] = $header;
        return $this;
    }
    public function footer(string $footer): static
    {
        $this->data['footer'] = $footer;
        return $this;
    }
}