<?php

declare(strict_types=1);

namespace Core\View\Component;

/**
 * Composant de navigation générique : barre horizontale, sidebar verticale,
 * sous-menus à profondeur illimitée (dropdown en horizontal, accordéon en
 * vertical, flyout quand la sidebar est repliée), menu mobile, badges,
 * attributs par item, et slots (logo, actions, recherche...).
 *
 * ── Fournir les items ────────────────────────────────────────────────────
 * Tableaux, NavItem, ou slots répétables — les trois se combinent :
 *
 *   <x-nav :items="[
 *       NavItem::link('Accueil', '/', 'home'),
 *       NavItem::group('Produits', [
 *           NavItem::link('Logiciels', '/produits/logiciels', 'soft'),
 *           NavItem::group('Matériel', [
 *               NavItem::link('Écrans', '/produits/ecrans', 'screens'),
 *           ], 'hardware'),
 *       ], 'products'),
 *   ]" active="/produits/ecrans" />
 *
 *   <x-nav active="{{ $currentKey }}">
 *       <x-slot:brand><a href="/"><img src="/logo.svg" alt="Logo"></a></x-slot:brand>
 *       <x-slot:item label="Accueil" url="/" key="home" />
 *       <x-slot:item :passed="!$user->isAdmin()" label="Admin" url="/admin" badge="3" />
 *       <x-slot:item url="/compte"><span>Mon compte</span></x-slot:item>
 *       <x-slot:end><x-button href="/login">Connexion</x-button></x-slot:end>
 *   </x-nav>
 *
 * ── Champs d'un item ─────────────────────────────────────────────────────
 * type     link (défaut) | button | separator | header | custom
 * key      identifiant (défaut : url) — sert à 'active', 'badges', 'overrides'
 * label    texte (ÉCHAPPÉ)           content  HTML libre de confiance (remplace label)
 * url      lien (les schémas dangereux comme javascript: sont neutralisés)
 * icon     nom Svg (ou alias) | path SVG brut | ['name'=>…,'class'=>…] |
 *          instance de composant Svg | HTML de confiance (cf. resolveIcon)
 *  title    infobulle native
 * badge    5 | 'new' | true (pastille) | ['text','variant','max','dot','title','class','attributes']
 * children sous-items, à toute profondeur
 * attributes / wrapperAttributes   attributs HTML du <a>/<button> et du <li>
 *          (toute clé inconnue de l'item — data-*, aria-*, x-on:click... — y est aussi reportée)
 * class / wrapperClass / submenuClass / iconClass / labelClass   classes en plus
 * target, rel, disabled, align (left|right : dropdown horizontal)
 * active   true | false | null   force/interdit l'état actif
 * match    exact | prefix | none  comparaison avec la page active
 * aliases  autres clés/URL qui activent l'item
 * open     true | false | null    sous-menu ouvert au chargement
 * passed | hidden | visible=false   masque l'item (aussi dans les tableaux)
 *
 * ── Propriétés du composant ──────────────────────────────────────────────
 * items, active (string|string[]), match (exact|prefix, défaut exact),
 * orientation, variant (default|pills|underline|sidebar), size (sm|md|lg),
 * collapsible (burger mobile), sidebarCollapsible, hideable, defaultCollapsed,
 * defaultHidden, width, collapsedWidth, accordion (un seul sous-menu ouvert par
 * niveau), id, class, attributes, label (aria-label), labels (textes UI),
 * classes (classes supplémentaires par zone : root, list, link, icon, label,
 * badge, submenu, header, separator, end),
 * badges ['key' => valeur] — pose un badge sur un item de n'importe quel niveau,
 * overrides ['key' => [...patch] | fn(array $item): array] — modifie n'importe
 * quel item (attributs, badge, hidden, children...) à n'importe quel niveau,
 * aggregateBadges (défaut true : somme des badges enfants sur le parent, calculée
 * côté navigateur et donc toujours à jour), hideZeroBadges,
 * persistOpen (défaut true : mémorise les sous-menus ouverts), badgesUrl +
 * badgesInterval (interrogation périodique d'une route JSON { clé: valeur }).
 *
 * ── Badges : store JavaScript ────────────────────────────────────────────
 * Les badges passés en PHP ('badge', 'badges') ne sont que les valeurs de départ :
 * l'affichage est piloté par le store Alpine 'navBadges', modifiable de partout
 * (aucun lien avec l'endroit où le menu est construit) :
 *   navBadges.set('notifications', 12);
 *   navBadges.set('notifications', { text: 12, variant: 'danger' });
 *   navBadges.inc('users'); navBadges.dec('users'); navBadges.set('users', null);
 *   window.dispatchEvent(new CustomEvent('nav:badges', { detail: { users: 5 } }));
 * La clé est celle de l'item ; sans clé, '#' + chemin (ex. '#2-1').
 *
 * Voir NavItem (constructeur fluide) et NavTree (find/update/add/remove...).
 */
class Nav extends Component
{
    private const VARIANTS = ['default', 'pills', 'underline', 'sidebar'];
    private const SIZES = ['sm', 'md', 'lg'];
    private const ORIENTATIONS = ['horizontal', 'vertical'];
    private const MATCH_MODES = ['exact', 'prefix', 'none'];
    private const TYPES = ['link', 'button', 'separator', 'header', 'custom'];
    private const LINKABLE_TYPES = ['link', 'button'];
    private const BADGE_VARIANTS = ['default', 'success', 'warning', 'danger', 'info', 'neutral'];
    private const SAFE_URL_SCHEMES = ['http', 'https', 'mailto', 'tel'];

    /** Clés d'item gérées par le composant ; toute autre clé scalaire devient un attribut HTML. */
    private const KNOWN_KEYS = [
        'type',
        'key',
        'label',
        'url',
        'href',
        'icon',
        'badge',
        'content',
        'children',
        'title',
        'class',
        'wrapperClass',
        'submenuClass',
        'iconClass',
        'labelClass',
        'attributes',
        'wrapperAttributes',
        'target',
        'rel',
        'disabled',
        'active',
        'match',
        'aliases',
        'open',
        'align',
        'passed',
        'hidden',
        'visible',
        'keepEmpty',
    ];

    private const DEFAULT_LABELS = [
        'nav' => 'Navigation principale',
        'open_menu' => 'Ouvrir le menu',
        'close_menu' => 'Fermer le menu',
        'expand' => 'Développer la navigation',
        'collapse' => 'Réduire la navigation',
        'hide' => 'Masquer la navigation',
        'show' => 'Afficher la navigation',
    ];

    protected function getViewName(): string
    {
        return 'components.nav';
    }

    protected function getViewData(): array
    {
        $data = $this->data;

        $variant = $this->pick($data['variant'] ?? null, self::VARIANTS, 'default');
        $isSidebar = $variant === 'sidebar';
        $orientation = $isSidebar ? 'vertical' : $this->pick($data['orientation'] ?? null, self::ORIENTATIONS, 'horizontal');
        $isVertical = $orientation === 'vertical';
        $size = $this->pick($data['size'] ?? null, self::SIZES, 'md');

        // Attributs HTML libres du <nav>. 'id', 'class' et 'style' sont extraits
        // pour être fusionnés proprement (l'ancienne vue émettait deux id="" et
        // ignorait celui passé dans 'attributes').
        $attributes = $this->arr($data['attributes'] ?? null);
        $id = $this->sanitizeId((string) ($data['id'] ?? $attributes['id'] ?? 'nav'));
        $userStyle = trim((string) ($attributes['style'] ?? ''));
        $extraClass = trim(implode(' ', array_filter([
            (string) ($data['class'] ?? ''),
            (string) ($attributes['class'] ?? ''),
        ])));
        $rootAttributes = $this->attributesToString($attributes, ['id', 'class', 'style', 'x-data', 'aria-label']);

        // --- Items -------------------------------------------------------
        $items = $this->collectItems($data['items'] ?? null);
        $items = NavTree::setBadges($items, $this->arr($data['badges'] ?? null));
        $items = NavTree::updateMany($items, $this->arr($data['overrides'] ?? null));
        $items = $this->normalizeList($items, $this->toBool($data['hideZeroBadges'] ?? null, true));
        $items = $this->assignPaths($items);
        $items = $this->resolveCurrent(
            $items,
            $data['active'] ?? null,
            $this->pick($data['match'] ?? null, ['exact', 'prefix'], 'exact')
        );

        // Graine du store de badges, relations parent -> enfants (agrégation côté
        // navigateur) et signature de la structure (invalide l'état mémorisé).
        $badgeSeed = [];
        $badgeKids = [];
        $sigParts = [];
        NavTree::walk($items, function (array $item) use (&$badgeSeed, &$badgeKids, &$sigParts): void {
            if (!in_array($item['type'], self::LINKABLE_TYPES, true)) {
                return;
            }
            $key = $this->badgeKey($item);
            $sigParts[] = $item['_path'] . ':' . $key;
            if ($item['badge'] !== null) {
                $badgeSeed[$key] = $this->badgeToSeed($item['badge']);
            }
            if ($item['children'] !== []) {
                $badgeKids[$key] = array_values(array_map(
                    fn(array $child): string => $this->badgeKey($child),
                    array_filter(
                        $item['children'],
                        static fn(array $child): bool => in_array($child['type'], self::LINKABLE_TYPES, true)
                    )
                ));
            }
        });
        $signature = substr(md5(implode('|', $sigParts)), 0, 12);

        $badgesUrl = $this->safeUrl($data['badgesUrl'] ?? null);
        $badgesInterval = max(5, (int) ($data['badgesInterval'] ?? 60));

        $openMap = [];
        NavTree::walk($items, static function (array $item) use (&$openMap): void {
            if ($item['children'] !== []) {
                $open = $item['open'] ?? $item['_trail'];
                if ($open) {
                    $openMap[$item['_path']] = true;
                }
            }
        });

        // Les états "repli" et "masquage" n'ont de sens que si le bouton qui
        // permet de les défaire existe (sinon un état mémorisé pourrait
        // enfermer la sidebar dans un état sans issue).
        $sidebarCollapsible = $isSidebar && $this->toBool($data['sidebarCollapsible'] ?? null, false);
        $hideable = $isSidebar && $this->toBool($data['hideable'] ?? null, false);

        $width = $this->cssLength($data['width'] ?? null, '16rem');
        $collapsedWidth = $this->cssLength($data['collapsedWidth'] ?? null, '4.5rem');
        $defaultCollapsed = $sidebarCollapsible && $this->toBool($data['defaultCollapsed'] ?? null, false);
        $defaultHidden = $hideable && $this->toBool($data['defaultHidden'] ?? null, false);

        $labels = self::DEFAULT_LABELS;
        foreach ($this->arr($data['labels'] ?? null) as $k => $v) {
            if (isset($labels[$k]) && is_string($v) && $v !== '') {
                $labels[$k] = $v;
            }
        }
        if (is_string($data['label'] ?? null) && $data['label'] !== '') {
            $labels['nav'] = $data['label'];
        }

        $classes = [];
        foreach ($this->arr($data['classes'] ?? null) as $zone => $value) {
            if (is_string($zone) && is_string($value)) {
                $classes[$zone] = $value;
            }
        }

        $rootStyle = $isSidebar
            ? trim('width: ' . ($defaultHidden ? '0px' : ($defaultCollapsed ? $collapsedWidth : $width)) . '; ' . $userStyle)
            : $userStyle;

        return array_merge($data, [
            'id' => $id,
            'items' => $items,
            'variant' => $variant,
            'orientation' => $orientation,
            'size' => $size,
            'isSidebar' => $isSidebar,
            'isVertical' => $isVertical,
            'collapsible' => $this->toBool($data['collapsible'] ?? null, true),
            'sidebarCollapsible' => $sidebarCollapsible,
            'hideable' => $hideable,
            'defaultCollapsed' => $defaultCollapsed,
            'defaultHidden' => $defaultHidden,
            'width' => $width,
            'collapsedWidth' => $collapsedWidth,
            'accordion' => $this->toBool($data['accordion'] ?? null, false),
            'openMap' => $openMap,
            'badgeSeed' => $badgeSeed,
            'badgeKids' => $badgeKids,
            'aggregate' => $this->toBool($data['aggregateBadges'] ?? null, true),
            'hideZero' => $this->toBool($data['hideZeroBadges'] ?? null, true),
            'signature' => $signature,
            'persistOpen' => $isSidebar && $this->toBool($data['persistOpen'] ?? null, true),
            'badgesUrl' => $badgesUrl,
            'badgesInterval' => $badgesInterval,
            'labels' => $labels,
            'classes' => $classes,
            'extraClass' => $extraClass,
            'rootAttributes' => $rootAttributes,
            'rootStyle' => $rootStyle,
            'useCustomContent' => $items === [] && $this->hasSlot('slot'),
            // Rendu d'attributs sûr (noms validés, valeurs échappées) pour la vue.
            'attrs' => fn(array $attrs, array $except = []): string => $this->attributesToString($attrs, $except),
        ]);
    }

    // ------------------------------------------------------------------
    // Collecte et normalisation des items
    // ------------------------------------------------------------------

    /** Items du tableau + items déclarés en <x-slot:item>, en NavItem-converti. */
    private function collectItems(mixed $items): array
    {
        $list = NavTree::toArrays(is_array($items) ? $items : []);

        foreach ($this->getSlots('item') as $slot) {
            $list[] = $this->slotToItem($slot);
        }

        return $list;
    }

    private function slotToItem(Slot $slot): array
    {
        $item = [];

        // <x-slot:item wrapper-class="..."> : les clés kebab-case connues
        // sont ramenées en camelCase ; les autres (data-*, aria-*) restent telles quelles.
        foreach ($slot->attributes as $key => $value) {
            if (is_string($key) && str_contains($key, '-')) {
                $camel = lcfirst(str_replace(' ', '', ucwords(str_replace('-', ' ', $key))));
                if (in_array($camel, self::KNOWN_KEYS, true)) {
                    $key = $camel;
                }
            }
            $item[$key] = $value;
        }

        if (!$slot->isEmpty()) {
            // Contenu HTML libre : remplace 'label' au rendu.
            $item['content'] = $slot->content;
        }

        return $item;
    }

    /**
     * Normalise une liste : masque les items cachés, applique les valeurs par
     * défaut, retire les groupes vidés et nettoie les séparateurs orphelins.
     */
    private function normalizeList(array $items, bool $hideZero): array
    {
        $out = [];

        foreach ($items as $raw) {
            $item = is_array($raw) ? $this->normalizeItem($raw, $hideZero) : null;
            if ($item !== null) {
                $out[] = $item;
            }
        }

        return NavTree::cleanSeparators($out);
    }

    private function normalizeItem(array $raw, bool $hideZero): ?array
    {
        if (
            $this->flag($raw['passed'] ?? null) || $this->flag($raw['hidden'] ?? null)
            || (array_key_exists('visible', $raw) && !$this->flag($raw['visible'], true))
        ) {
            return null;
        }

        $type = strtolower((string) ($raw['type'] ?? 'link'));
        $type = $type === 'divider' ? 'separator' : $type;
        $type = in_array($type, self::TYPES, true) ? $type : 'link';

        // Toute clé inconnue (data-*, aria-*, x-on:click...) devient un attribut
        // HTML ; 'attributes' explicite l'emporte en cas de conflit.
        $extras = [];
        foreach ($raw as $name => $value) {
            if (
                is_string($name) && $name !== '' && $name[0] !== '_'
                && !in_array($name, self::KNOWN_KEYS, true) && (is_scalar($value) || $value === null)
            ) {
                $extras[$name] = $value;
            }
        }

        $content = isset($raw['content']) && trim((string) $raw['content']) !== '' ? (string) $raw['content'] : null;

        $item = [
            'type' => $type,
            'key' => null,
            'label' => (string) ($raw['label'] ?? ''),
            'url' => null,
            'icon' => $this->resolveIcon($raw['icon'] ?? null),
            'badge' => null,
            'content' => $content,
            'title' => isset($raw['title']) && $raw['title'] !== '' ? (string) $raw['title'] : null,
            'class' => trim((string) ($raw['class'] ?? '')),
            'wrapperClass' => trim((string) ($raw['wrapperClass'] ?? '')),
            'submenuClass' => trim((string) ($raw['submenuClass'] ?? '')),
            'iconClass' => trim((string) ($raw['iconClass'] ?? '')),
            'labelClass' => trim((string) ($raw['labelClass'] ?? '')),
            'attributes' => array_merge($extras, $this->arr($raw['attributes'] ?? null)),
            'wrapperAttributes' => $this->arr($raw['wrapperAttributes'] ?? null),
            'target' => null,
            'rel' => null,
            'disabled' => false,
            'active' => ($raw['active'] ?? null) === null ? null : $this->flag($raw['active']),
            'match' => in_array($raw['match'] ?? null, self::MATCH_MODES, true) ? $raw['match'] : null,
            'aliases' => array_values(array_filter(
                $this->arr($raw['aliases'] ?? null),
                static fn(mixed $a): bool => is_string($a) && $a !== ''
            )),
            'open' => ($raw['open'] ?? null) === null ? null : $this->flag($raw['open']),
            'align' => ($raw['align'] ?? 'left') === 'right' ? 'right' : 'left',
            'children' => [],
            '_path' => '',
            '_current' => false,
            '_trail' => false,
            '_score' => 0,
        ];

        if (!in_array($type, self::LINKABLE_TYPES, true)) {
            return $item;
        }

        $children = $this->normalizeList($this->arr($raw['children'] ?? null), $hideZero);
        $url = $this->safeUrl($raw['url'] ?? $raw['href'] ?? null);

        // Un groupe qui n'a plus d'enfant (permissions, filtres...) et pas de
        // lien propre n'est qu'un bouton vide : on le retire.
        if (
            $children === [] && array_key_exists('children', $raw) && $url === null
            && $type === 'link' && !$this->flag($raw['keepEmpty'] ?? null)
        ) {
            return null;
        }

        $key = $raw['key'] ?? $url;
        $target = isset($raw['target']) && $raw['target'] !== '' ? (string) $raw['target'] : null;

        $item['key'] = is_scalar($key) && (string) $key !== '' ? (string) $key : null;
        $item['url'] = $url;
        $item['badge'] = $this->normalizeBadge($raw['badge'] ?? null, $hideZero);
        $item['target'] = $target;
        $item['rel'] = isset($raw['rel']) && $raw['rel'] !== ''
            ? (string) $raw['rel']
            : ($target === '_blank' ? 'noopener noreferrer' : null);
        $item['disabled'] = $this->flag($raw['disabled'] ?? null);
        $item['children'] = $children;

        return $item;
    }

    /**
     * Badge normalisé : ['text','variant','dot','class','title','attributes','count','aggregate'] ou null.
     * Accepte un scalaire, true (pastille) ou un tableau de configuration.
     */
    private function normalizeBadge(mixed $badge, bool $hideZero): ?array
    {
        if ($badge === null || $badge === false || $badge === '' || $badge === []) {
            return null;
        }

        $config = match (true) {
            $badge === true => ['dot' => true],
            is_array($badge) => $badge,
            default => ['text' => $badge],
        };

        $dot = !empty($config['dot']);
        $text = $config['text'] ?? null;
        $count = null;

        if (!$dot) {
            if (!is_scalar($text) || (string) $text === '') {
                return null;
            }
            if (is_numeric($text)) {
                $count = $text + 0;
                if ($count == 0 && $hideZero) {
                    return null;
                }
                $max = $config['max'] ?? 99;
                $text = ($max !== null && $count > $max) ? $max . '+' : (string) $text;
            }
        }

        $variant = in_array($config['variant'] ?? null, self::BADGE_VARIANTS, true) ? $config['variant'] : 'default';

        return [
            'text' => $dot ? '' : (string) $text,
            'variant' => $variant,
            'dot' => $dot,
            'class' => trim((string) ($config['class'] ?? '')),
            'title' => isset($config['title']) && $config['title'] !== '' ? (string) $config['title'] : null,
            'attributes' => $this->arr($config['attributes'] ?? null),
            'count' => is_int($count) || is_float($count) ? $count : null,
            'aggregate' => false,
            'raw' => $dot ? '' : (string) ($config['text'] ?? ''),
            'max' => array_key_exists('max', $config) ? ($config['max'] === null ? null : (int) $config['max']) : 99,
        ];
    }

    /** Clé du store pour un item : sa clé, sinon '#chemin' (stable, identique côté vue). */
    private function badgeKey(array $item): string
    {
        return $item['key'] ?? ('#' . $item['_path']);
    }

    /** Badge normalisé -> valeur de départ du store JavaScript. */
    private function badgeToSeed(array $badge): array
    {
        $seed = ['variant' => $badge['variant']];
        if ($badge['dot']) {
            $seed['dot'] = true;
        } else {
            $seed['text'] = $badge['raw'];
            $seed['max'] = $badge['max'];
        }
        if ($badge['title'] !== null) {
            $seed['title'] = $badge['title'];
        }
        if ($badge['class'] !== '') {
            $seed['class'] = $badge['class'];
        }

        return $seed;
    }

    /** Somme des badges numériques des enfants, posée sur un parent sans badge propre (usage PHP direct). */
    private function aggregateBadges(array $items): array
    {
        foreach ($items as $i => $item) {
            $item['children'] = $this->aggregateBadges($item['children']);

            if ($item['badge'] === null && $item['children'] !== []) {
                $sum = 0;
                foreach ($item['children'] as $child) {
                    $sum += $child['badge']['count'] ?? 0;
                }
                if ($sum > 0) {
                    $item['badge'] = [
                        'text' => $sum > 99 ? '99+' : (string) $sum,
                        'variant' => 'default',
                        'dot' => false,
                        'class' => '',
                        'title' => null,
                        'attributes' => [],
                        'count' => $sum,
                        'aggregate' => true,
                    ];
                }
            }

            $items[$i] = $item;
        }

        return $items;
    }

    /** Chemin stable '0', '2-1', '2-1-0'... (index dans la liste finale) : sert d'identifiant d'état Alpine. */
    private function assignPaths(array $items, string $prefix = ''): array
    {
        foreach ($items as $i => $item) {
            $path = $prefix === '' ? (string) $i : $prefix . '-' . $i;
            $item['_path'] = $path;
            $item['children'] = $this->assignPaths($item['children'], $path);
            $items[$i] = $item;
        }

        return $items;
    }

    // ------------------------------------------------------------------
    // Item actif
    // ------------------------------------------------------------------

    /**
     * Désigne UN item courant (le meilleur score) plutôt que tous ceux qui
     * correspondent, et marque ses ancêtres comme "trail". Seul l'item courant
     * reçoit aria-current="page" ; ses parents sont seulement mis en avant et ouverts.
     *
     * Score : clé exacte > url exacte > alias > préfixe (le plus long gagne).
     * Un item avec active=true est toujours courant ; active=false ne l'est jamais.
     */
    private function resolveCurrent(array $items, mixed $active, string $defaultMatch): array
    {
        $targets = [];
        foreach (is_array($active) ? $active : [$active] as $value) {
            if (is_string($value) && $value !== '') {
                $targets[] = ['raw' => $value, 'path' => $this->pathOf($value)];
            }
        }

        $items = $this->scoreItems($items, $targets, $defaultMatch);

        $best = 0;
        NavTree::walk($items, static function (array $item) use (&$best): void {
            $best = max($best, $item['_score']);
        });

        $taken = false;

        return $this->markCurrent($items, $best, $taken);
    }

    private function scoreItems(array $items, array $targets, string $defaultMatch): array
    {
        foreach ($items as $i => $item) {
            $item['_score'] = 0;

            if (
                in_array($item['type'], self::LINKABLE_TYPES, true)
                && $item['active'] !== false && $item['match'] !== 'none'
            ) {
                $mode = $item['match'] ?? $defaultMatch;
                foreach ($targets as $target) {
                    $item['_score'] = max($item['_score'], $this->score($item, $target, $mode));
                }
            }

            $item['children'] = $this->scoreItems($item['children'], $targets, $defaultMatch);
            $items[$i] = $item;
        }

        return $items;
    }

    private function score(array $item, array $target, string $mode): int
    {
        $candidates = [];
        if ($item['key'] !== null) {
            $candidates[] = [$item['key'], 10000];
        }
        if ($item['url'] !== null) {
            $candidates[] = [$item['url'], 9000];
        }
        foreach ($item['aliases'] as $alias) {
            $candidates[] = [$alias, 8000];
        }

        $best = 0;
        foreach ($candidates as [$candidate, $weight]) {
            $path = $this->pathOf($candidate);

            if ($candidate === $target['raw']) {
                $best = max($best, $weight + strlen($candidate));
            } elseif ($path !== '' && $path === $target['path']) {
                $best = max($best, $weight - 100 + strlen($path));
            } elseif (
                $mode === 'prefix' && str_starts_with($path, '/') && $path !== '/'
                && str_starts_with($target['path'], $path . '/')
            ) {
                $best = max($best, strlen($path));
            }
        }

        return $best;
    }

    private function markCurrent(array $items, int $best, bool &$taken): array
    {
        foreach ($items as $i => $item) {
            $linkable = in_array($item['type'], self::LINKABLE_TYPES, true);
            $forced = $linkable && $item['active'] === true;
            $wins = $linkable && $item['active'] !== false && $best > 0 && $item['_score'] === $best && !$taken;

            if ($wins) {
                $taken = true;
            }

            $item['_current'] = $forced || $wins;
            $item['children'] = $this->markCurrent($item['children'], $best, $taken);
            $item['_trail'] = false;
            foreach ($item['children'] as $child) {
                if ($child['_current'] || $child['_trail']) {
                    $item['_trail'] = true;
                    break;
                }
            }

            $items[$i] = $item;
        }

        return $items;
    }

    /** Chemin comparable : sans query/fragment ni slash final ('/' reste '/'). */
    private function pathOf(string $value): string
    {
        $value = (string) preg_replace('/[?#].*$/', '', $value);
        if ($value === '') {
            return '';
        }
        $trimmed = rtrim($value, '/');

        return $trimmed === '' ? '/' : $trimmed;
    }

    // ------------------------------------------------------------------
    // Utilitaires
    // ------------------------------------------------------------------

    /**
     * Attributs HTML sûrs : noms validés (pas d'injection via la clé),
     * valeurs échappées, null/false ignorés, true => attribut booléen.
     * Les noms Alpine (@click, :class, x-on:click.prevent) sont acceptés.
     */
    private function attributesToString(array $attributes, array $except = []): string
    {
        $except = array_map('strtolower', $except);
        $html = [];

        foreach ($attributes as $name => $value) {
            if (!is_string($name) || in_array(strtolower($name), $except, true)) {
                continue;
            }
            if (!preg_match('/^[a-zA-Z_:@][a-zA-Z0-9_:.@-]*$/', $name)) {
                continue;
            }
            if ($value === null || $value === false) {
                continue;
            }
            if ($value === true) {
                $html[] = $name;
                continue;
            }
            if (is_array($value) || (is_object($value) && !$value instanceof \Stringable)) {
                continue;
            }
            $html[] = $name . '="' . htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8') . '"';
        }

        return implode(' ', $html);
    }

    /** Refuse javascript:, data:, vbscript:... ; accepte chemins relatifs, ancres, http(s), mailto, tel. */
    private function safeUrl(mixed $url): ?string
    {
        if (!is_scalar($url) || trim((string) $url) === '') {
            return null;
        }

        $url = trim((string) $url);
        $probe = (string) preg_replace('/[\x00-\x20]+/', '', $url);

        if (preg_match('/^([a-z][a-z0-9+.\-]*):/i', $probe, $m) && !in_array(strtolower($m[1]), self::SAFE_URL_SCHEMES, true)) {
            return null;
        }

        return $url;
    }

    private function sanitizeId(string $id): string
    {
        $id = trim((string) preg_replace('/[^A-Za-z0-9_-]+/', '-', $id), '-');

        return $id === '' ? 'nav' : $id;
    }

    private function cssLength(mixed $value, string $default): string
    {
        return is_string($value) && preg_match('/^\d+(\.\d+)?(px|rem|em|%|vw|ch)$/', trim($value))
            ? trim($value)
            : $default;
    }

    private function pick(mixed $value, array $allowed, string $default): string
    {
        return is_string($value) && in_array($value, $allowed, true) ? $value : $default;
    }

    /** Booléen tolérant : accepte true/false, 1/0 et les chaînes "true"/"false"/"0"/"" d'un template. */
    private function flag(mixed $value, bool $default = false): bool
    {
        return $this->toBool($value, $default);
    }

    private function toBool(mixed $value, bool $default): bool
    {
        if ($value === null) {
            return $default;
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $default;
    }

    private function arr(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }
    /**
     * Résout l'icône d'un item en HTML. Accepte, dans l'ordre :
     *   1) null / false / 'none' / ''        → aucune icône
     *   2) un composant instancié            → rendu tel quel (ex: new Svg(...))
     *   3) un tableau de paramètres Svg      → ['name'=>…, 'path'=>…, 'class'=>…]
     *   4) un nom/alias d'icône Svg          → 'home', 'user', 'pencil'…
     *   5) un path SVG brut                  → 'M12 4.5v15m7.5-7.5h-15'
     *   6) du HTML brut (contient '<')       → rendu tel quel
     *   7) un nom inconnu                    → repli visuel de Svg (carré)
     *
     * Le SVG produit remplit son conteneur (size='none' + h-full w-full) :
     * c'est le wrapper rendu par la vue qui fixe la taille effective.
     */
    private function resolveIcon(mixed $icon): ?string
    {
        if ($icon === null || $icon === false || $icon === 'none' || $icon === '') {
            return null;
        }

        // Composant déjà instancié.
        if ($icon instanceof Component) {
            return $icon->render();
        }

        // Paramètres Svg : on force 'size' à 'none' et on garantit h-full w-full
        // pour que l'icône épouse le wrapper ; l'appelant peut ajouter d'autres
        // classes ('class' => 'text-red-500').
        if (is_array($icon)) {
            $params = $icon;
            $params['size'] = 'none';
            $params['class'] = trim('h-full w-full ' . ($params['class'] ?? ''));
            return $this->renderSvg($params);
        }

        if (!is_scalar($icon)) {
            return null;
        }

        $icon = (string) $icon;
        if ($icon === '') {
            return null;
        }

        // HTML brut (ex: <svg> écrit à la main, ou rendu d'un <x-svg>).
        if (str_contains($icon, '<')) {
            return $icon;
        }

        // Icône enregistrée par son nom (ou alias).
        if (Svg::has($icon)) {
            return $this->renderSvg(['name' => $icon, 'size' => 'none', 'class' => 'h-full w-full']);
        }

        // Path SVG brut.
        if (preg_match('/^[MmLlHhVvCcSsQqTtAaZz][\s\d.,\-]/', $icon) === 1) {
            return $this->renderSvg(['path' => $icon, 'size' => 'none', 'class' => 'h-full w-full']);
        }

        // Nom inconnu : Svg affiche son icône de repli (carré) — la faute de
        // frappe reste visible plutôt que silencieuse.
        return $this->renderSvg(['name' => $icon, 'size' => 'none', 'class' => 'h-full w-full']);
    }

    private function renderSvg(array $params): string
    {
        return (new Svg($this->factory, $params))->render();
    }
}