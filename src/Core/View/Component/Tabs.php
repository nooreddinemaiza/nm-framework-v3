<?php

declare(strict_types=1);

namespace Core\View\Component;

/**
 * Onglets. Les icônes se fournissent comme pour Button (voir HasIcon) :
 *
 * 1) Nom d'une icône Svg :
 *    <x-slot:components label="Profil" icon="user" />
 *
 * 2) Paramètres Svg (path perso, classes...) :
 *    <x-slot:components label="Stats" :icon="['name' => 'chart', 'class' => 'text-emerald-600']" />
 *
 * 3) Path SVG brut, 4) composant instancié, 5) HTML brut (rendu tel quel).
 *
 * Paramètres du composant :
 * - variant      : 'default' (segmenté) | 'pills' | 'underline' | 'soft' | 'outline'
 *                  | 'boxed' (onglets "dossier") | 'minimal' | 'vertical'
 * - size         : 'sm' | 'md' (défaut) | 'lg'  → taille du texte ET de l'icône
 * - iconPosition : 'left' (défaut) | 'right'    (surchargeable par onglet)
 * - fullWidth    : les onglets se partagent toute la largeur
 * - active       : index de l'onglet actif au départ
 * - sticky / stickyPosition / stickyOffset : liste collée pendant le défilement
 * - panelClass   : classes ajoutées à chaque panneau (ex: 'p-4')
 *
 * Paramètres par onglet : key, label, icon, iconPosition, badge, badgeClass,
 * tabBtnAction, disabled.
 *
 * Store Alpine `tabs` : donner un `id` au composant et, si besoin, une `key`
 * à chaque onglet permet de modifier badge, label, icône (HTML), contenu et
 * état depuis n'importe où : Alpine.store('tabs').setBadge('orders', 'pending', 5).
 * Voir tabs.view.php pour l'API complète.
 */
class Tabs extends Component
{
    use HasIcon;

    /** Taille des onglets → taille de l'icône Svg. */
    private const ICON_SIZES = [
        'sm' => 'xs',
        'md' => 'sm',
        'lg' => 'md',
    ];

    private array $tabItems = [];

    /** Le <script> du store n'est émis qu'une fois (premier Tabs rendu). */
    private static bool $storeEmitted = false;

    protected function getViewName(): string
    {
        return 'components.tabs';
    }

    protected function getViewData(): array
    {
        $attrs = $this->data['attributes'] ?? [];
        $opt = fn(string $key, mixed $default) => $attrs[$key] ?? ($this->data[$key] ?? $default);

        $size = array_key_exists((string) $opt('size', 'md'), self::ICON_SIZES)
            ? (string) $opt('size', 'md')
            : 'md';

        $this->extractTabsFromSlots(self::ICON_SIZES[$size]);

        return array_merge($this->data, [
            'components' => $this->tabItems,
            'active' => $opt('active', 0),
            'variant' => $opt('variant', 'default'),
            'size' => $size,
            'iconPosition' => $opt('iconPosition', 'left') === 'right' ? 'right' : 'left',
            'fullWidth' => (bool) $opt('fullWidth', false),
            'panelClass' => (string) $opt('panelClass', ''),

            // 'sticky' : colle la liste d'onglets en haut (ou en bas) du
            // viewport pendant que le contenu défile en dessous.
            // 'stickyOffset' décale ce point de fixation (ex: hauteur d'un
            // header fixe) ; 'stickyPosition' choisit le bord concerné.
            'sticky' => $opt('sticky', false),
            'stickyPosition' => $opt('stickyPosition', 'top'), // top | bottom
            'stickyOffset' => $opt('stickyOffset', '0'),

            'attributes' => $attrs,

            // JS du store Alpine `tabs` : fourni ici (et non écrit dans la vue)
            // pour ne pas passer par le compilateur de templates.
            'storeScript' => $this->consumeStoreScript(),
        ]);
    }

    private function consumeStoreScript(): string
    {
        if (self::$storeEmitted) {
            return '';
        }
        self::$storeEmitted = true;

        return self::storeScript();
    }

    /**
     * <script> du store Alpine `tabs` (idempotent côté navigateur : un second
     * chargement ne redéfinit pas le store). Public pour pouvoir l'inclure
     * dans un layout si on préfère le charger une fois pour toutes.
     */
    public static function storeScript(): string
    {
        return '<script>' . <<<'JS'
(function () {
    function define() {
        if (window.Alpine.store('tabs')) return;

        const emit = (name, detail) => window.dispatchEvent(new CustomEvent(name, { detail: detail }));
        const normBadge = (v) => (v === null || v === undefined || v === '' || v === false) ? null : String(v);

        window.Alpine.store('tabs', {
            groups: {},

            // Appelé par le x-data de chaque composant tabs.
            register(id, meta) {
                this.groups[id] = {
                    active: meta.active || 0,
                    tabs: (meta.tabs || []).map((t) => ({
                        key: t.key === undefined ? null : t.key,
                        label: t.label || '',
                        badge: normBadge(t.badge),
                        disabled: !!t.disabled,
                        icon: null,     // null = icône rendue par le serveur
                        content: null,  // null = contenu rendu par le serveur
                    })),
                };
            },
            unregister(id) { delete this.groups[id]; },

            // ref : index (nombre) ou clé (attribut `key` du slot).
            index(id, ref) {
                const g = this.groups[id];
                if (!g) return -1;
                if (typeof ref === 'number') return g.tabs[ref] ? ref : -1;
                return g.tabs.findIndex((t) => t.key === ref);
            },
            get(id, ref) {
                const i = this.index(id, ref);
                return i < 0 ? null : this.groups[id].tabs[i];
            },

            activate(id, ref) {
                const i = this.index(id, ref);
                if (i < 0) return false;
                const t = this.groups[id].tabs[i];
                if (t.disabled) return false;
                if (this.groups[id].active !== i) {
                    this.groups[id].active = i;
                    emit('tabs:change', { id: id, index: i, key: t.key });
                }
                return true;
            },

            // props : { label, badge, icon, content, disabled } (toutes optionnelles)
            update(id, ref, props) {
                const t = this.get(id, ref);
                if (!t) { console.warn('[tabs] onglet introuvable :', id, ref); return this; }
                if ('label' in props) t.label = String(props.label ?? '');
                if ('badge' in props) t.badge = normBadge(props.badge);
                if ('icon' in props) t.icon = props.icon;       // HTML ; null = icône serveur ; '' = aucune
                if ('content' in props) t.content = props.content; // HTML ; null = contenu serveur
                if ('disabled' in props) this.setDisabled(id, ref, props.disabled);
                return this;
            },

            setBadge(id, ref, value) { return this.update(id, ref, { badge: value }); },
            clearBadge(id, ref) { return this.update(id, ref, { badge: null }); },
            incrementBadge(id, ref, step) {
                const t = this.get(id, ref);
                if (t) t.badge = String((parseInt(t.badge, 10) || 0) + (step === undefined ? 1 : step));
                return this;
            },
            setLabel(id, ref, text) { return this.update(id, ref, { label: text }); },
            setIcon(id, ref, html) { return this.update(id, ref, { icon: html }); },
            setContent(id, ref, html) { return this.update(id, ref, { content: html }); },

            setDisabled(id, ref, disabled) {
                const i = this.index(id, ref);
                if (i < 0) return this;
                const g = this.groups[id];
                g.tabs[i].disabled = !!disabled;
                // L'onglet actif vient d'être désactivé : bascule sur le premier actif.
                if (disabled && g.active === i) {
                    const next = g.tabs.findIndex((t) => !t.disabled);
                    if (next >= 0) this.activate(id, next);
                }
                return this;
            },

            // Charge du HTML depuis une URL et l'affiche comme contenu de l'onglet.
            async loadContent(id, ref, url, options) {
                const t = this.get(id, ref);
                if (!t) return;
                try {
                    const r = await fetch(url, Object.assign({
                        credentials: 'same-origin',
                        headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    }, options || {}));
                    if (!r.ok) throw new Error('HTTP ' + r.status);
                    t.content = await r.text();
                } catch (e) {
                    console.error('[tabs] loadContent :', e);
                }
            },

            // Charge la valeur du badge depuis une URL : JSON { count | badge | total } ou texte brut.
            async loadBadge(id, ref, url, options) {
                const t = this.get(id, ref);
                if (!t) return;
                try {
                    const r = await fetch(url, Object.assign({
                        credentials: 'same-origin',
                        headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                    }, options || {}));
                    if (!r.ok) throw new Error('HTTP ' + r.status);
                    const raw = await r.text();
                    let value = raw.trim();
                    try {
                        const data = JSON.parse(raw);
                        value = (data !== null && typeof data === 'object')
                            ? (data.count ?? data.badge ?? data.total ?? null)
                            : data;
                    } catch (e) { /* texte brut */ }
                    t.badge = normBadge(value);
                } catch (e) {
                    console.error('[tabs] loadBadge :', e);
                }
            },
        });
    }

    if (window.Alpine && window.Alpine.store) define();
    else document.addEventListener('alpine:init', define);
})();
JS . '</script>';
    }

    /**
     * Extrait les onglets normalisés depuis les <x-slot:components> reçus
     * (un par onglet, répétés). L'icône est résolue ici en HTML final, comme
     * Button::resolveIcon(), la vue n'a donc qu'à l'afficher.
     */
    private function extractTabsFromSlots(string $iconSize): void
    {
        if ($this->tabItems !== []) {
            return;
        }

        foreach ($this->getSlots('components') as $slot) {
            $position = $slot->attr('iconPosition', null);

            $this->tabItems[] = [
                'key' => $slot->attr('key'),
                'label' => $slot->attr('label', 'Onglet'),
                'icon' => $this->renderIcon($slot->attr('icon', ''), $iconSize),
                'iconPosition' => in_array($position, ['left', 'right'], true) ? $position : null,
                'badge' => $slot->attr('badge'),
                'badgeClass' => $slot->attr('badgeClass', ''),
                'tabBtnAction' => $slot->attr('tabBtnAction', ''),
                'content' => $slot->content,
                'disabled' => $slot->attr('disabled', false),
            ];
        }
    }

    /**
     * Usage impératif. $icon accepte les mêmes formes que dans un template
     * (nom Svg, tableau de paramètres, path, HTML brut).
     */
    public function tab(string $label, string|array $icon = '', ?string $badge = null, ?callable $content = null): static
    {
        $this->slots->start('components:' . count($this->tabItems), [
            'label' => $label,
            'icon' => $icon,
            'badge' => $badge,
        ]);

        if ($content !== null) {
            $content();
        }

        $this->slots->end();
        return $this;
    }

    public function tabs(array $tabs): static
    {
        foreach ($tabs as $tab) {
            $this->tab($tab['label'], $tab['icon'] ?? '', $tab['badge'] ?? null, $tab['content'] ?? null);
        }
        return $this;
    }
}