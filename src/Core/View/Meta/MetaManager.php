<?php

declare(strict_types=1);

namespace Core\View\Meta;

use Core\View\Escaper;

/**
 * Centralise le <title>, les balises <meta> (name="..." et property="...",
 * pour Open Graph / Twitter Cards) et les <link> de la page.
 *
 * N'importe quelle vue, layout, partial ou composant rendu au cours d'une
 * même requête peut appeler title()/meta()/og()/link() (typiquement via
 * @title(...), @meta(...), @og(...) dans un template) ; le layout n'a plus
 * qu'à afficher le résultat une seule fois dans son <head> via @metaTags.
 * Cela évite de devoir faire remonter ces informations à la main depuis une
 * vue enfant vers le layout parent.
 */
final class MetaManager
{
    private ?string $title = null;
    private ?string $titleSuffix = null;
    private ?string $titleSeparator = ' - ';

    /** @var array<string, string> nom -> contenu, pour <meta name="..."> */
    private array $namedTags = [];

    /** @var array<string, string> propriété -> contenu, pour <meta property="..."> (og:, twitter:...) */
    private array $propertyTags = [];

    /** @var list<array{rel: string, href: string, attributes: array<string, string>}> */
    private array $links = [];

    public function title(string $title): static
    {
        $this->title = $title;

        return $this;
    }

    /**
     * Suffixe ajouté après le titre courant lors du rendu (ex: nom du site).
     */
    public function titleSuffix(string $suffix, string $separator = ' - '): static
    {
        $this->titleSuffix = $suffix;
        $this->titleSeparator = $separator;

        return $this;
    }

    public function meta(string $name, string $content): static
    {
        $this->namedTags[$name] = $content;

        return $this;
    }

    public function description(string $content): static
    {
        return $this->meta('description', $content);
    }

    /**
     * Balise <meta property="..."> — utilisée par Open Graph / Twitter Cards.
     */
    public function property(string $property, string $content): static
    {
        $this->propertyTags[$property] = $content;

        return $this;
    }

    /**
     * Raccourci pour property('og:xxx', ...).
     */
    public function og(string $property, string $content): static
    {
        return $this->property('og:' . $property, $content);
    }

    /**
     * Raccourci pour property('twitter:xxx', ...).
     */
    public function twitter(string $property, string $content): static
    {
        return $this->property('twitter:' . $property, $content);
    }

    /**
     * @param array<string, string> $attributes attributs supplémentaires (ex: ['type' => 'image/png'])
     */
    public function link(string $rel, string $href, array $attributes = []): static
    {
        $this->links[] = ['rel' => $rel, 'href' => $href, 'attributes' => $attributes];

        return $this;
    }

    public function canonical(string $href): static
    {
        return $this->link('canonical', $href);
    }

    public function hasTitle(): bool
    {
        return $this->title !== null;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function renderTitle(): string
    {
        if ($this->title === null) {
            return '';
        }

        $title = $this->title;

        if ($this->titleSuffix !== null) {
            $title .= $this->titleSeparator . $this->titleSuffix;
        }

        return '<title>' . Escaper::escape($title) . '</title>';
    }

    public function renderTags(): string
    {
        $html = [];

        foreach ($this->namedTags as $name => $content) {
            $html[] = sprintf(
                '<meta name="%s" content="%s">',
                Escaper::escape($name),
                Escaper::escape($content)
            );
        }

        foreach ($this->propertyTags as $property => $content) {
            $html[] = sprintf(
                '<meta property="%s" content="%s">',
                Escaper::escape($property),
                Escaper::escape($content)
            );
        }

        foreach ($this->links as $link) {
            $attributePairs = [sprintf('rel="%s"', Escaper::escape($link['rel']))];

            foreach ($link['attributes'] as $attrName => $attrValue) {
                $attributePairs[] = sprintf('%s="%s"', Escaper::escape($attrName), Escaper::escape($attrValue));
            }

            $attributePairs[] = sprintf('href="%s"', Escaper::escape($link['href']));

            $html[] = '<link ' . implode(' ', $attributePairs) . '>';
        }

        return implode("\n", $html);
    }

    /**
     * Rendu complet : titre + toutes les balises meta/link, prêt à afficher
     * dans le <head> du layout.
     */
    public function render(): string
    {
        $parts = array_filter([$this->renderTitle(), $this->renderTags()], static fn (string $s): bool => $s !== '');

        return implode("\n", $parts);
    }
}