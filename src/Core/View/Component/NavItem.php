<?php

declare(strict_types=1);

namespace Core\View\Component;

/**
 * Constructeur fluide et immuable d'un item de <x-nav>. Chaque méthode
 * retourne une copie : un NavItem peut être réutilisé comme gabarit.
 *
 *   NavItem::link('Utilisateurs', '/dashboard/users', 'users')
 *       ->icon('<i class="fa-solid fa-users"></i>')
 *       ->badge(5, 'danger')
 *       ->attr('data-turbo', 'false')
 *       ->when($user->can('users.view'));
 *
 *   NavItem::group('Administration', [
 *       NavItem::link('Groupes', '/dashboard/groups', 'groups'),
 *       NavItem::group('Avancé', [ NavItem::link('Journal', '/logs', 'logs') ]),
 *   ], 'administration')->icon('<i class="fa-solid fa-toolbox"></i>');
 *
 * Un NavItem peut être mis partout où <x-nav> attend un tableau d'items
 * (y compris dans 'children'), ou converti avec toArray().
 */
final class NavItem
{
    /** @param array<string, mixed> $data */
    private function __construct(private array $data)
    {
    }

    // --- Fabriques -----------------------------------------------------

    public static function link(string $label, ?string $url = null, ?string $key = null): self
    {
        return new self(array_filter(
            ['type' => 'link', 'label' => $label, 'url' => $url, 'key' => $key],
            static fn(mixed $v): bool => $v !== null
        ));
    }

    /**
     * Item avec sous-menu (dropdown en horizontal, accordéon en vertical).
     *
     * @param list<NavItem|array<string, mixed>> $children
     */
    public static function group(string $label, array $children = [], ?string $key = null): self
    {
        return new self(array_filter(
            ['type' => 'link', 'label' => $label, 'children' => $children, 'key' => $key],
            static fn(mixed $v): bool => $v !== null
        ));
    }

    /** Item-action (<button>) : à combiner avec attr('x-on:click', '...'). */
    public static function button(string $label, ?string $key = null): self
    {
        return new self(array_filter(
            ['type' => 'button', 'label' => $label, 'key' => $key],
            static fn(mixed $v): bool => $v !== null
        ));
    }

    public static function header(string $label): self
    {
        return new self(['type' => 'header', 'label' => $label]);
    }

    public static function separator(): self
    {
        return new self(['type' => 'separator']);
    }

    /** Bloc libre : $html est rendu tel quel (HTML de confiance). */
    public static function custom(string $html): self
    {
        return new self(['type' => 'custom', 'content' => $html]);
    }

    /** @param array<string, mixed>|self $item */
    public static function from(array|self $item): self
    {
        return $item instanceof self ? $item : new self($item);
    }

    // --- Contenu -------------------------------------------------------

    public function key(string $key): self
    {
        return $this->with('key', $key);
    }

    public function label(string $label): self
    {
        return $this->with('label', $label);
    }

    public function url(?string $url): self
    {
        return $this->with('url', $url);
    }

    /** HTML de confiance (<i class="..."></i>, <svg>...). */
    public function icon(array|string $html): self
    {
        return $this->with('icon', $html);
    }

    /** HTML de confiance remplaçant le texte du libellé. */
    public function content(string $html): self
    {
        return $this->with('content', $html);
    }

    public function title(?string $title): self
    {
        return $this->with('title', $title);
    }

    /**
     * Badge : scalaire (5, 'new') ou tableau ['text', 'variant', 'max', 'dot',
     * 'title', 'class', 'attributes']. $variant : default | success | warning
     * | danger | info | neutral.
     *
     * @param string|int|float|bool|array<string, mixed>|null $badge
     */
    public function badge(string|int|float|bool|array|null $badge, ?string $variant = null): self
    {
        if ($variant !== null && $badge !== null && $badge !== false) {
            $badge = match (true) {
                $badge === true => ['dot' => true, 'variant' => $variant],
                is_array($badge) => array_merge($badge, ['variant' => $variant]),
                default => ['text' => $badge, 'variant' => $variant],
            };
        }

        return $this->with('badge', $badge);
    }

    /** Pastille sans texte. */
    public function dot(string $variant = 'default', ?string $title = null): self
    {
        return $this->with('badge', ['dot' => true, 'variant' => $variant, 'title' => $title]);
    }

    // --- Attributs / classes (sur n'importe quel item, enfants compris) --

    /** Attribut HTML sur l'élément cliquable (<a>/<button>). true => attribut booléen. */
    public function attr(string $name, string|int|float|bool|null $value = true): self
    {
        $c = clone $this;
        $c->data['attributes'][$name] = $value;

        return $c;
    }

    /** @param array<string, string|int|float|bool|null> $attributes */
    public function attrs(array $attributes): self
    {
        $c = clone $this;
        $c->data['attributes'] = array_merge($c->data['attributes'] ?? [], $attributes);

        return $c;
    }

    /** Attribut HTML sur le <li> englobant. */
    public function wrapperAttr(string $name, string|int|float|bool|null $value = true): self
    {
        $c = clone $this;
        $c->data['wrapperAttributes'][$name] = $value;

        return $c;
    }

    /** Classes ajoutées au lien. */
    public function class(string $classes): self
    {
        return $this->append('class', $classes);
    }

    /** Classes ajoutées au <li>. */
    public function wrapperClass(string $classes): self
    {
        return $this->append('wrapperClass', $classes);
    }

    /** Classes ajoutées au <ul> du sous-menu. */
    public function submenuClass(string $classes): self
    {
        return $this->append('submenuClass', $classes);
    }

    public function iconClass(string $classes): self
    {
        return $this->append('iconClass', $classes);
    }

    public function labelClass(string $classes): self
    {
        return $this->append('labelClass', $classes);
    }

    // --- Comportement --------------------------------------------------

    public function target(?string $target): self
    {
        return $this->with('target', $target);
    }

    public function disabled(bool $disabled = true): self
    {
        return $this->with('disabled', $disabled);
    }

    /** Forcer l'état actif (true), ou l'interdire (false). null = automatique. */
    public function active(?bool $active = true): self
    {
        return $this->with('active', $active);
    }

    /** Comment comparer à la page active : 'exact' | 'prefix' | 'none'. */
    public function match(string $mode): self
    {
        return $this->with('match', $mode);
    }

    /**
     * Autres clés/URL qui rendent cet item actif (ex: pages de détail).
     *
     * @param list<string> $aliases
     */
    public function aliases(array $aliases): self
    {
        return $this->with('aliases', $aliases);
    }

    /** Sous-menu ouvert/fermé au chargement (par défaut : ouvert si un enfant est actif). */
    public function open(?bool $open = true): self
    {
        return $this->with('open', $open);
    }

    /** Alignement du dropdown horizontal : 'left' | 'right'. */
    public function align(string $align): self
    {
        return $this->with('align', $align);
    }

    /** N'affiche l'item que si $condition est vraie (remplace les `if` autour de l'ajout). */
    public function when(bool $condition): self
    {
        return $this->with('hidden', !$condition);
    }

    public function hidden(bool $hidden = true): self
    {
        return $this->with('hidden', $hidden);
    }

    /** Conserver un groupe même s'il n'a (plus) aucun enfant. */
    public function keepEmpty(bool $keep = true): self
    {
        return $this->with('keepEmpty', $keep);
    }

    // --- Enfants -------------------------------------------------------

    /** @param list<NavItem|array<string, mixed>> $children */
    public function children(array $children): self
    {
        return $this->with('children', $children);
    }

    /** @param NavItem|array<string, mixed> $child */
    public function child(self|array $child): self
    {
        $c = clone $this;
        $c->data['children'] = [...($c->data['children'] ?? []), $child];

        return $c;
    }

    /** @param NavItem|array<string, mixed> ...$children */
    public function withChildren(self|array ...$children): self
    {
        $c = clone $this;
        $c->data['children'] = [...($c->data['children'] ?? []), ...$children];

        return $c;
    }

    // --- Sortie --------------------------------------------------------

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $data = $this->data;

        if (isset($data['children']) && is_array($data['children'])) {
            $data['children'] = NavTree::toArrays($data['children']);
        }

        return $data;
    }

    // --- Interne -------------------------------------------------------

    private function with(string $key, mixed $value): self
    {
        $c = clone $this;
        $c->data[$key] = $value;

        return $c;
    }

    private function append(string $key, string $classes): self
    {
        return $this->with($key, trim(((string) ($this->data[$key] ?? '')) . ' ' . $classes));
    }
}