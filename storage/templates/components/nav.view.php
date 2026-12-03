<?php
/*
 * Vue du composant <x-nav>. Toutes les données arrivent déjà normalisées
 * par Core\View\Component\Nav::getViewData() (items, état actif, badges,
 * chemins...) : cette vue ne fait que du rendu. Le contrat de variables avec
 * Nav.php est INCHANGÉ par rapport à la version précédente.
 *
 * Tailwind : toutes les classes sont écrites en entier dans ce fichier afin
 * que le scanner JIT les trouve — ajouter ce fichier au "content" de
 * tailwind.config. Mode sombre : variantes dark:. Alpine.js 3 requis.
 * Tailwind >= 3.4 recommandé (h-dvh, max-h-dvh). Le style [x-cloak] est
 * injecté automatiquement par le script ci-dessous.
 *
 * ATTENTION : $js() et $esc() renvoient déjà du texte échappé pour un attribut
 * HTML. Ne jamais les passer dans {{ }} (double échappement) : toujours {!! !!}.
 *
 * ── Modèle de mise en page (cause racine des débordements corrigée) ───────
 * Avant : la sidebar avait min-h-screen, donc sa hauteur grandissait avec son
 * contenu ; la zone défilante n'était jamais contrainte et les items sortaient
 * de la page. Les flyouts/tooltips étaient en "absolute" dans une zone qui
 * défile (donc rognés), et la sidebar n'avait aucun z-index (les menus passaient
 * sous le contenu principal).
 *
 * Maintenant, pour la sidebar :
 *   <nav>  sticky, h-dvh, z-40, flex-col         → hauteur FIXE, jamais plus grande que l'écran
 *     ├─ en-tête   (flex-shrink-0)
 *     ├─ panneau   (min-h-0 flex-1 overflow-y-auto) → SEULE zone qui défile
 *     └─ pied "end" (flex-shrink-0)
 *   Replié : flyouts et infobulles en position:fixed, placés en JS et bornés
 *   à la fenêtre (ils ne sont jamais rognés par le défilement du panneau).
 *   Menu vertical hors sidebar : même principe (max-h-dvh + panneau défilant).
 *   Barre horizontale : items sur plusieurs lignes si besoin, dropdowns bornés
 *   et basculés à droite s'ils dépassent, panneau mobile défilant.
 *
 * ── Fonctions ─────────────────────────────────────────────────────────────
 * 1. Sidebar repliée : le groupe parent de la page courante est coloré (fond,
 *    texte, liseré à gauche) ; il l'est aussi pendant que son flyout est ouvert.
 * 2. Badges pilotés par un store Alpine ('navBadges'), accessible de n'importe
 *    où en JavaScript, à n'importe quel niveau de l'arbre, via la clé de l'item :
 *
 *      navBadges.set('notifications', 12);
 *      navBadges.set('notifications', { text: 12, variant: 'danger', max: 99 });
 *      navBadges.inc('users');  navBadges.dec('users', 2);
 *      navBadges.set('realtime', true);            // pastille
 *      navBadges.clear('users');  navBadges.clearAll();
 *      window.dispatchEvent(new CustomEvent('nav:badges', { detail: { users: 5 } }));
 *
 *    Les appels faits avant le démarrage d'Alpine sont mis en file puis rejoués.
 *    Les groupes affichent la somme (et la variante la plus sévère) de leurs
 *    enfants quand ils n'ont pas de badge propre (aggregateBadges).
 *    Option : badges-url="/api/nav/badges" (JSON { clé: valeur }) interrogée
 *    toutes les badges-interval secondes (60 par défaut, 5 minimum), en pause
 *    quand l'onglet est masqué.
 * 3. Sous-menus ouverts mémorisés (localStorage, invalidés si la structure du
 *    menu change : persist-open="false" pour désactiver).
 * 4. L'item courant est ramené dans la zone visible au chargement et au dépliage.
 * 5. Événements window : 'nav:collapse' ({ collapsed }) et 'nav:hide' ({ hidden }).
 * 6. Attributs data-nav-collapsed / data-nav-hidden sur <nav> (pour la mise en
 *    page principale : ex. group/nav ou sélecteurs CSS).
 */

// Valeurs par défaut défensives (si Nav.php n'est pas encore à jour).
$badgeSeed = $badgeSeed ?? [];
$badgeKids = $badgeKids ?? [];
$aggregate = $aggregate ?? true;
$hideZero = $hideZero ?? true;
$signature = $signature ?? '';
$persistOpen = $persistOpen ?? true;
$badgesUrl = $badgesUrl ?? null;
$badgesInterval = $badgesInterval ?? 60;

// Règle : un seul groupe ouvert à la fois par niveau (ouvrir un groupe ferme
// ses frères). Forcée ici, quelle que soit la valeur transmise par Nav.php.
$accordion = true;

$esc = static fn(mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$js = static fn(mixed $v): string => htmlspecialchars(
    (string) json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG),
    ENT_QUOTES,
    'UTF-8'
);
$join = static fn(string ...$parts): string => trim((string) preg_replace(
    '/\s+/',
    ' ',
    implode(' ', array_filter($parts, static fn(string $p): bool => $p !== ''))
));

// ------------------------------------------------------------------
// Thème : tout le style Tailwind est ici, un seul endroit à modifier.
// ------------------------------------------------------------------
$scrollbar = '[scrollbar-width:thin] [scrollbar-color:theme(colors.zinc.300)_transparent] dark:[scrollbar-color:theme(colors.zinc.700)_transparent]';

$T = [
    'root' => [
        // Hauteur fixe = hauteur de l'écran : c'est le panneau interne qui défile.
        'sidebar' => 'sticky top-0 z-40 flex h-screen h-dvh max-h-screen max-h-dvh flex-shrink-0 flex-col self-start overflow-visible border-r border-zinc-200/80 bg-white transition-[width] duration-200 ease-in-out motion-reduce:transition-none dark:border-zinc-800/80 dark:bg-zinc-950',
        // Menu vertical hors sidebar : jamais plus haut que l'écran, panneau défilant.
        'vertical' => 'relative flex max-h-screen max-h-dvh w-full min-w-0 flex-col border-b border-zinc-200/80 bg-white dark:border-zinc-800/80 dark:bg-zinc-950',
        'bar' => 'relative z-30 w-full border-b border-zinc-200/80 bg-white/80 backdrop-blur-xl dark:border-zinc-800/80 dark:bg-zinc-950/80',
    ],
    'link' => [
        'base' => 'group relative flex items-center gap-2.5 font-medium outline-none transition-all duration-150 motion-reduce:transition-none focus-visible:ring-2 focus-visible:ring-emerald-500/70 focus-visible:ring-offset-2 focus-visible:ring-offset-white dark:focus-visible:ring-emerald-400/70 dark:focus-visible:ring-offset-zinc-950',
        'disabled' => 'cursor-not-allowed text-zinc-300 dark:text-zinc-700',
        'default' => [
            'idle' => 'text-zinc-500 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-zinc-50',
            'trail' => 'text-zinc-900 dark:text-zinc-50',
            'current' => 'font-semibold text-emerald-600 dark:text-emerald-400',
        ],
        'pills' => [
            'idle' => 'text-zinc-600 hover:bg-zinc-100 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-800/70 dark:hover:text-zinc-50',
            'trail' => 'bg-zinc-100 text-zinc-900 dark:bg-zinc-800/70 dark:text-zinc-50',
            'current' => 'bg-zinc-900 text-white shadow-sm hover:bg-zinc-800 dark:bg-white dark:text-zinc-900 dark:hover:bg-zinc-200',
        ],
        'underline' => [
            'idle' => 'border-b-2 border-transparent text-zinc-500 hover:border-zinc-300 hover:text-zinc-900 dark:text-zinc-400 dark:hover:border-zinc-600 dark:hover:text-zinc-50',
            'trail' => 'border-b-2 border-zinc-300 text-zinc-900 dark:border-zinc-600 dark:text-zinc-50',
            'current' => 'border-b-2 border-emerald-500 text-emerald-600 dark:border-emerald-400 dark:text-emerald-400',
        ],
        'menu' => [
            'idle' => 'text-zinc-600 hover:bg-zinc-100 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-800/70 dark:hover:text-zinc-50',
            'trail' => 'text-zinc-900 hover:bg-zinc-100 dark:text-zinc-50 dark:hover:bg-zinc-800/70',
            'current' => 'bg-emerald-50 font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/10 dark:bg-emerald-400/10 dark:text-emerald-300 dark:ring-emerald-400/20',
        ],
    ],
    'trailCollapsed' => 'bg-emerald-50 font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/10 before:absolute before:inset-y-2.5 before:-left-2 before:w-1 before:rounded-r-full before:bg-emerald-500 dark:bg-emerald-400/10 dark:text-emerald-300 dark:ring-emerald-400/20 dark:before:bg-emerald-400',
    'flyoutOpen' => 'bg-zinc-100 text-zinc-900 dark:bg-zinc-800 dark:text-zinc-50',
    'shape' => ['pills' => 'rounded-full', 'underline' => 'rounded-none'],
    'size' => [
        'sm' => 'text-xs px-2.5 py-1.5',
        'md' => 'text-sm px-3 py-2',
        'lg' => 'text-base px-4 py-2.5',
    ],
    'gap' => ['sm' => 'gap-4', 'md' => 'gap-6', 'lg' => 'gap-8'],
    'py' => ['sm' => 'py-1.5', 'md' => 'py-2.5', 'lg' => 'py-3'],
    'icon' => 'flex flex-shrink-0 items-center justify-center text-[0.95em] leading-none opacity-60 transition-opacity group-hover:opacity-100',
    'iconSize' => [
        'sm' => 'h-4 w-4',
        'md' => 'h-5 w-5',
        'lg' => 'h-6 w-6',
    ],
    'iconCurrent' => 'opacity-100',
    'badge' => [
        'base' => 'ml-auto inline-flex min-w-[1.25rem] items-center justify-center rounded-full px-1.5 py-0.5 text-[10px] font-semibold leading-none tabular-nums ring-1 ring-inset',
        'default' => 'bg-emerald-50 text-emerald-700 ring-emerald-600/15 dark:bg-emerald-400/10 dark:text-emerald-300 dark:ring-emerald-400/20',
        'success' => 'bg-green-50 text-green-700 ring-green-600/15 dark:bg-green-400/10 dark:text-green-300 dark:ring-green-400/20',
        'warning' => 'bg-amber-50 text-amber-800 ring-amber-600/20 dark:bg-amber-400/10 dark:text-amber-300 dark:ring-amber-400/20',
        'danger' => 'bg-red-50 text-red-700 ring-red-600/15 dark:bg-red-400/10 dark:text-red-300 dark:ring-red-400/20',
        'info' => 'bg-sky-50 text-sky-700 ring-sky-600/15 dark:bg-sky-400/10 dark:text-sky-300 dark:ring-sky-400/20',
        'neutral' => 'bg-zinc-100 text-zinc-700 ring-zinc-500/15 dark:bg-zinc-800 dark:text-zinc-300 dark:ring-zinc-600/30',
    ],
    'dotBase' => 'ml-auto h-2 w-2 flex-shrink-0 rounded-full',
    'dot' => [
        'default' => 'bg-emerald-500',
        'success' => 'bg-green-500',
        'warning' => 'bg-amber-500',
        'danger' => 'bg-red-500',
        'info' => 'bg-sky-500',
        'neutral' => 'bg-zinc-400',
    ],
    'chevron' => 'h-4 w-4 flex-shrink-0 text-zinc-400 transition-transform duration-150 motion-reduce:transition-none dark:text-zinc-500',
    // fixed : position posée en JS (placeTip), jamais rognée par le défilement du panneau.
    'tooltip' => 'pointer-events-none fixed z-50 -translate-y-1/2 whitespace-nowrap rounded-lg bg-zinc-900 px-2.5 py-1.5 text-xs font-medium text-white opacity-0 shadow-xl ring-1 ring-white/10 transition-opacity duration-150 group-hover:opacity-100 group-focus-visible:opacity-100 dark:bg-zinc-800',
    'collapsedDot' => 'absolute right-2 top-1.5 h-2.5 w-2.5 rounded-full ring-2 ring-white dark:ring-zinc-950',
    // Dropdown horizontal : borné à la fenêtre, défile s'il est trop long.
    'dropdown' => 'absolute z-30 mt-2 flex max-h-[calc(100dvh-5rem)] min-w-[14rem] max-w-[calc(100vw-1rem)] flex-col gap-0.5 overflow-y-auto overscroll-contain rounded-xl border border-zinc-200 bg-white p-1.5 shadow-xl shadow-zinc-900/10 ring-1 ring-black/5 dark:border-zinc-800 dark:bg-zinc-900 dark:shadow-black/40 dark:ring-white/5',
    'accordion' => 'mt-1 ml-5 flex flex-col gap-0.5 border-l border-zinc-200 pl-3 dark:border-zinc-800',
    // Flyout de sidebar repliée : fixed, borné en hauteur, défile seul.
    'flyout' => 'fixed z-50 flex max-h-[calc(100dvh-1rem)] min-w-[14rem] max-w-[calc(100vw-5rem)] flex-col gap-0.5 overflow-y-auto overscroll-contain rounded-xl border border-zinc-200 bg-white p-1.5 shadow-xl shadow-zinc-900/10 ring-1 ring-black/5 dark:border-zinc-800 dark:bg-zinc-900 dark:shadow-black/40 dark:ring-white/5',
    'flyoutTitle' => 'select-none px-2.5 pb-1.5 pt-1 text-[11px] font-semibold uppercase tracking-widest text-zinc-400 dark:text-zinc-500',
    'header' => 'select-none text-[11px] font-semibold uppercase tracking-widest text-zinc-400 dark:text-zinc-500',
    'sepV' => 'my-2 border-t border-zinc-200/80 dark:border-zinc-800/80',
    'sepH' => 'mx-1 h-5 w-px self-center bg-zinc-200 dark:bg-zinc-800',
    'iconButton' => 'inline-flex flex-shrink-0 items-center justify-center rounded-lg p-1.5 text-zinc-400 transition-colors hover:bg-zinc-100 hover:text-zinc-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500/70 dark:text-zinc-500 dark:hover:bg-zinc-800 dark:hover:text-zinc-200 dark:focus-visible:ring-emerald-400/70',
    'burger' => 'ml-auto inline-flex items-center justify-center rounded-lg p-2 text-zinc-500 transition-colors hover:bg-zinc-100 hover:text-zinc-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500/70 md:hidden dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-zinc-200 dark:focus-visible:ring-emerald-400/70',
    'showButton' => 'fixed left-0 top-3 z-[70] rounded-r-xl border border-l-0 border-zinc-200 bg-white p-3 pr-4 text-zinc-500 shadow-md transition-colors hover:bg-zinc-50 hover:text-zinc-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500/70 dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-zinc-200',
    'divider' => 'border-zinc-200/80 dark:border-zinc-800/80',
    'scroll' => $scrollbar,
];

// Barre de défilement fine dans les listes flottantes (flyout, dropdown).
$T['flyout'] .= ' ' . $scrollbar;
$T['dropdown'] .= ' ' . $scrollbar;

$txDropdown = 'x-transition:enter="transition ease-out duration-100" x-transition:enter-start="opacity-0 scale-95" x-transition:enter-end="opacity-100 scale-100" x-transition:leave="transition ease-in duration-75" x-transition:leave-start="opacity-100 scale-100" x-transition:leave-end="opacity-0 scale-95"';
$txAccordion = 'x-transition:enter="transition-all ease-out duration-150" x-transition:enter-start="opacity-0 -translate-y-1" x-transition:enter-end="opacity-100 translate-y-0" x-transition:leave="transition-all ease-in duration-100" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"';

$iconChevron = '<svg class="' . $T['chevron'] . '" x-bind:class="{ \'rotate-180\': %s }" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"%s><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.168l3.71-3.938a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z" clip-rule="evenodd" /></svg>';
$iconPanelCollapse = '<svg class="h-4 w-4 transition-transform duration-150 motion-reduce:transition-none" x-bind:class="{ \'rotate-180\': collapsed }" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M12.79 5.23a.75.75 0 01-.02 1.06L8.832 10l3.938 3.71a.75.75 0 11-1.04 1.08l-4.5-4.25a.75.75 0 010-1.08l4.5-4.25a.75.75 0 011.06.02z" clip-rule="evenodd" /></svg>';
$iconPanelClose = '<svg class="h-4 w-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M6.28 5.22a.75.75 0 00-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 101.06 1.06L10 11.06l3.72 3.72a.75.75 0 101.06-1.06L11.06 10l3.72-3.72a.75.75 0 00-1.06-1.06L10 8.94 6.28 5.22z" clip-rule="evenodd" /></svg>';
$iconPanelOpen = '<svg class="h-4 w-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M7.21 14.77a.75.75 0 01.02-1.06L11.168 10 7.23 6.29a.75.75 0 111.04-1.08l4.5 4.25a.75.75 0 010 1.08l-4.5 4.25a.75.75 0 01-1.06-.02z" clip-rule="evenodd" /></svg>';

$gap = $T['gap'][$size] ?? $T['gap']['md'];
$py = $T['py'][$size] ?? $T['py']['md'];
$sizeClass = $T['size'][$size] ?? $T['size']['md'];
$iconSizeClass = $T['iconSize'][$size] ?? $T['iconSize']['md'];

// ------------------------------------------------------------------
// Script global (une seule fois par page, même avec plusieurs <x-nav>) :
// règle [x-cloak] + store des badges. Rendu via {!! !!} : le contenu n'est
// jamais analysé par le moteur de templates.
// ------------------------------------------------------------------
$storeScript = <<<'JS'
(function () {
    if (!document.getElementById('nav-cloak-style')) {
        var st = document.createElement('style');
        st.id = 'nav-cloak-style';
        st.textContent = '[x-cloak]{display:none!important}';
        document.head.appendChild(st);
    }
    if (window.navBadges) { return; }

    var queue = [];
    var methods = ['set', 'setMany', 'seed', 'inc', 'dec', 'clear', 'clearAll', 'get'];
    var facade = {};
    var live = function () {
        return window.Alpine && window.Alpine.store ? window.Alpine.store('navBadges') : undefined;
    };

    // Façade utilisable avant le démarrage d'Alpine : les appels sont mis en file.
    methods.forEach(function (m) {
        facade[m] = function () {
            var s = live();
            if (s) { return s[m].apply(s, arguments); }
            queue.push([m, arguments]);
        };
    });
    window.navBadges = facade;

    var make = function () {
        return {
            items: {},
            init: function () {
                var self = this;
                queue.splice(0).forEach(function (q) { self[q[0]].apply(self, q[1]); });
                window.addEventListener('nav:badges', function (e) {
                    if (e.detail && typeof e.detail === 'object') { self.setMany(e.detail); }
                });
            },
            // true | nombre | texte | { text, variant, dot, max, title, class } | null (= retirer)
            norm: function (v) {
                if (v === null || v === undefined || v === false || v === '') { return null; }
                var b = { text: '', count: null, variant: 'default', dot: false, title: null, max: 99, cls: '' };
                if (v === true) { b.dot = true; return b; }
                if (typeof v === 'object') {
                    if (v.dot) { b.dot = true; }
                    if (v.variant) { b.variant = v.variant; }
                    if (v.title) { b.title = v.title; }
                    if (v.max !== undefined && v.max !== null) { b.max = Number(v.max); }
                    if (v.class) { b.cls = v.class; }
                    if (b.dot) { return b; }
                    v = v.text;
                    if (v === null || v === undefined || v === '') { return null; }
                }
                b.text = String(v);
                if (!isNaN(Number(v))) { b.count = Number(v); }
                return b;
            },
            get: function (key) { return this.items[key] || null; },
            set: function (key, value) {
                var b = this.norm(value);
                if (b) { this.items[key] = b; } else { delete this.items[key]; }
            },
            setMany: function (map) {
                for (var k in map) { this.set(k, map[k]); }
            },
            // Valeurs initiales venues du serveur : ne remplacent jamais ce que le JS a déjà posé.
            seed: function (map) {
                for (var k in map) { if (!(k in this.items)) { this.set(k, map[k]); } }
            },
            inc: function (key, n) {
                n = n === undefined ? 1 : Number(n);
                var cur = this.items[key];
                var base = cur && cur.count !== null ? cur.count : 0;
                this.set(key, {
                    text: base + n,
                    variant: cur ? cur.variant : 'default',
                    max: cur ? cur.max : 99,
                    title: cur ? cur.title : null,
                    class: cur ? cur.cls : ''
                });
            },
            dec: function (key, n) { this.inc(key, -(n === undefined ? 1 : Number(n))); },
            clear: function (key) { delete this.items[key]; },
            clearAll: function () { this.items = {}; }
        };
    };

    var register = function () {
        if (!window.Alpine.store('navBadges')) { window.Alpine.store('navBadges', make()); }
    };
    if (window.Alpine) { register(); } else { document.addEventListener('alpine:init', register); }
})();
JS;

// ------------------------------------------------------------------
// Rendu récursif d'un item (<li>) — à toute profondeur.
// $ctx distingue les copies d'une même liste dans le DOM (desktop 'd',
// mobile 'm', vertical 'v') pour que les id restent uniques ; l'état
// ouvert/fermé, lui, est partagé par chemin ($item['_path']).
// ------------------------------------------------------------------

// Badge réactif : lit le store par clé d'item (clé explicite, sinon '#chemin').
$renderBadge = static function (array $item, bool $top) use ($js, $attrs): string {
    $k = $js($item['key'] ?? ('#' . $item['_path']));
    $show = 'hasBadge(' . $k . ')' . ($top ? ' && !collapsed' : '');
    $extra = $attrs($item['badge']['attributes'] ?? []);

    return '<span x-show="' . $show . '" x-cloak style="display:none"'
        . ' x-bind:class="badgeClass(' . $k . ')"'
        . ' x-bind:title="badgeTitle(' . $k . ')"'
        . ' x-bind:aria-label="badgeTitle(' . $k . ')"'
        . ' x-text="badgeText(' . $k . ')"'
        . ($extra !== '' ? ' ' . $extra : '') . '></span>';
};

$renderItem = function (array $item, string $orientation, int $depth, string $ctx) use (&$renderItem, $renderBadge, $T, $txDropdown, $txAccordion, $iconChevron, $esc, $js, $join, $attrs, $classes, $id, $isSidebar, $variant, $sizeClass, $iconSizeClass): string {
    $type = $item['type'];
    $vertical = $orientation === 'vertical';
    $top = $isSidebar && $depth === 0;

    $wrapperAttrs = $attrs($item['wrapperAttributes'], ['class']);
    $wrapperAttrs = $wrapperAttrs !== '' ? ' ' . $wrapperAttrs : '';

    // --- Séparateur --------------------------------------------------
    if ($type === 'separator') {
        $cls = $join($vertical ? $T['sepV'] : $T['sepH'], $item['class'], $classes['separator'] ?? '');

        return '<li role="presentation" aria-hidden="true" class="' . $esc($cls) . '"' . $wrapperAttrs . '></li>';
    }

    // --- En-tête de groupe -------------------------------------------
    if ($type === 'header') {
        $cls = $join(
            $T['header'],
            $vertical ? 'px-3 pb-1.5 pt-4 first:pt-1' : 'px-2',
            $item['class'],
            $classes['header'] ?? ''
        );
        $show = $top ? ' x-show="!collapsed" x-cloak' : '';

        return '<li role="presentation" class="' . $esc($cls) . '"' . $show . $wrapperAttrs . '>' . $esc($item['label']) . '</li>';
    }

    // --- Bloc libre (HTML de confiance) ------------------------------
    if ($type === 'custom') {
        $cls = $join($vertical ? 'w-full' : '', $item['class']);

        return '<li class="' . $esc($cls) . '"' . $wrapperAttrs . '>' . ($item['content'] ?? '') . '</li>';
    }

    // --- Lien / bouton / groupe --------------------------------------
    $children = $item['children'];
    $hasChildren = $children !== [];
    $current = $item['_current'];
    $trail = $item['_trail'];
    $disabled = $item['disabled'];
    $path = $item['_path'];
    $uid = $id . '-' . $ctx . '-' . $path;
    $submenuId = $uid . '-sub';
    $isButton = $hasChildren || $type === 'button';
    $tag = $isButton ? 'button' : 'a';
    $isDropdown = $hasChildren && !$vertical && $depth === 0;
    $topJs = $top ? 'true' : 'false';
    $label = $esc($item['label']);

    $styleKey = match (true) {
        $depth > 0, $variant === 'sidebar' => 'menu',
        $variant === 'underline' && $vertical => 'default',
        default => $variant,
    };
    $state = $disabled ? 'disabled' : ($current ? 'current' : ($trail ? 'trail' : 'idle'));
    $stateClass = $disabled ? $T['link']['disabled'] : $T['link'][$styleKey][$state];
    $shape = $depth > 0 ? 'rounded-lg' : ($variant === 'sidebar' ? 'rounded-xl' : ($T['shape'][$variant] ?? 'rounded-xl'));

    // Groupe de premier niveau d'une sidebar : son état visuel dépend du repli
    // (replié : coloré s'il contient la page courante, ou pendant que son flyout
    // est ouvert). Les classes d'état passent alors en liaison Alpine, pour ne
    // jamais entrer en conflit avec les classes statiques équivalentes.
    $marked = $current || $trail;
    $dynamicState = $top && $hasChildren && !$disabled;
    $staticState = $dynamicState ? '' : $stateClass;

    // Pas de w-full en horizontal (sinon il l'emporte sur w-auto et les
    // items s'étirent) ; justify-between/center du premier niveau de
    // sidebar est piloté par Alpine selon l'état replié.
    $linkClass = $join(
        $T['link']['base'],
        $shape,
        $sizeClass,
        $vertical ? 'w-full' : '',
        $vertical && !$top ? 'justify-between' : '',
        $staticState,
        $item['class'],
        $classes['link'] ?? ''
    );

    $a = 'class="' . $esc($linkClass) . '" data-nav-item data-nav-path="' . $path . '"';
    if ($item['key'] !== null) {
        $a .= ' data-nav-key="' . $esc($item['key']) . '"';
    }
    if ($top) {
        $a .= ' data-nav-top x-on:mouseenter="placeTip($el)" x-on:focus="placeTip($el)"';
        if ($dynamicState) {
            $normalCond = $marked ? '!collapsed' : '(!collapsed || flyout !== \'' . $path . '\')';
            $obj = '{ ' . $js('justify-center') . ': collapsed, ' . $js('justify-between') . ': !collapsed, '
                . $js($stateClass) . ': ' . $normalCond;
            $obj .= $marked
                ? ', ' . $js($T['trailCollapsed']) . ': collapsed'
                : ', ' . $js($T['flyoutOpen']) . ': collapsed && flyout === \'' . $path . '\'';
            $obj .= ' }';
            $a .= ' x-bind:class="' . $obj . '"';
        } else {
            $a .= ' x-bind:class="collapsed ? \'justify-center\' : \'justify-between\'"';
        }
        if ($item['label'] !== '') {
            $a .= ' x-bind:aria-label="collapsed ? ' . $js($item['label']) . ' : null"';
        }
    }
    if ($item['title'] !== null) {
        $a .= ' title="' . $esc($item['title']) . '"';
    }

    if ($tag === 'a') {
        if (!$disabled && $item['url'] !== null) {
            $a .= ' href="' . $esc($item['url']) . '"';
        }
        if ($item['target'] !== null) {
            $a .= ' target="' . $esc($item['target']) . '"';
        }
        if ($item['rel'] !== null) {
            $a .= ' rel="' . $esc($item['rel']) . '"';
        }
    } else {
        $a .= ' type="button"';
        if ($hasChildren) {
            $a .= ' data-nav-trigger aria-controls="' . $esc($submenuId) . '"'
                . ' x-on:click="toggle(\'' . $path . '\', ' . $topJs . ')"'
                . ' x-bind:aria-expanded="isOpen(\'' . $path . '\', ' . $topJs . ') ? \'true\' : \'false\'"';
        }
        if ($disabled) {
            $a .= ' disabled';
        }
    }
    if ($disabled) {
        $a .= ' aria-disabled="true" tabindex="-1"';
    }
    if ($current) {
        $a .= ' aria-current="page"';
    }

    // Attributs propres à l'item (data-*, aria-*, x-on:*...). Ceux que le
    // composant gère lui-même sont ignorés pour éviter les doublons.
    $extra = $attrs($item['attributes'], [
        'class',
        'href',
        'type',
        'role',
        'aria-current',
        'aria-expanded',
        'aria-controls',
        'aria-disabled',
        'tabindex',
    ]);
    if ($extra !== '') {
        $a .= ' ' . $extra;
    }

    $iconHtml = $item['icon'] !== null
        ? '<span class="' . $esc($join(
            $T['icon'],
            $iconSizeClass,
            $current ? $T['iconCurrent'] : '',
            $item['iconClass'],
            $classes['icon'] ?? ''
        )) . '" aria-hidden="true">' . $item['icon'] . '</span>'
        : '';
    $labelShow = $top ? ' x-show="!collapsed" x-cloak' : '';
    $labelHtml = '<span class="' . $esc($join('truncate', $item['labelClass'], $classes['label'] ?? '')) . '"' . $labelShow . '>'
        . ($item['content'] ?? $label) . '</span>';

    $innerClass = $top ? 'flex min-w-0 items-center gap-2' : 'flex min-w-0 flex-1 items-center gap-2';
    $innerDyn = $top ? ' x-bind:class="collapsed ? \'justify-center\' : \'flex-1\'"' : '';

    $html = '<' . $tag . ' ' . $a . '>';
    $html .= '<span class="' . $innerClass . '"' . $innerDyn . '>' . $iconHtml . $labelHtml . $renderBadge($item, $top) . '</span>';

    if ($hasChildren) {
        $html .= sprintf(
            $iconChevron,
            'isOpen(\'' . $path . '\', ' . $topJs . ')',
            $top ? ' x-show="!collapsed" x-cloak' : ''
        );
    }

    // Replié : pastille à la place du badge texte (masqué avec le libellé).
    // Réactive : suit le store (badge propre ou agrégat des enfants).
    if ($top) {
        $k = $js($item['key'] ?? ('#' . $path));
        $html .= '<span x-show="collapsed && hasBadge(' . $k . ')" x-cloak style="display:none"'
            . ' x-bind:class="collapsedDotClass(' . $k . ')"'
            . ' class="' . $esc($T['collapsedDot']) . '" aria-hidden="true"></span>';
    }

    // Replié : infobulle fixed (masquée quand le flyout du groupe est ouvert).
    if ($top && $item['label'] !== '') {
        $tipShow = $hasChildren ? 'collapsed && flyout !== \'' . $path . '\'' : 'collapsed';
        $html .= '<span x-show="' . $tipShow . '" x-cloak role="tooltip" class="' . $esc($T['tooltip']) . '">' . $label . '</span>';
    }

    $html .= '</' . $tag . '>';

    if ($hasChildren) {
        $childOrientation = $isDropdown ? 'vertical' : $orientation;
        $startsOpen = $item['open'] ?? $trail;
        $hiddenStyle = $startsOpen ? '' : ' style="display:none"';
        $submenuExtra = $join($item['submenuClass'], $classes['submenu'] ?? '');
        $listFlags = '';

        if ($isDropdown) {
            $ulClass = $join($T['dropdown'], $item['align'] === 'right' ? 'right-0' : 'left-0', $submenuExtra);
            $ulDyn = '';
            $tx = $txDropdown;
            $listFlags = ' data-nav-dropdown';
        } elseif ($top) {
            // Sidebar : accordéon inline, ou flyout fixed quand repliée.
            $ulClass = $join($submenuExtra);
            $ulDyn = ' x-bind:class="collapsed ? ' . $js($T['flyout']) . ' : ' . $js($T['accordion']) . '"';
            $tx = $txAccordion;
            $listFlags = ' data-nav-flyout';
        } else {
            $ulClass = $join($T['accordion'], $submenuExtra);
            $ulDyn = '';
            $tx = $txAccordion;
        }

        $html .= '<ul id="' . $esc($submenuId) . '" data-nav-list data-nav-orientation="vertical" data-nav-parent="' . $path . '"' . $listFlags
            . ' x-show="isOpen(\'' . $path . '\', ' . $topJs . ')" x-cloak' . $hiddenStyle . ' ' . $tx
            . ' class="' . $esc($ulClass) . '"' . $ulDyn . '>';

        if ($top && $item['label'] !== '') {
            $html .= '<li role="presentation" x-show="collapsed" x-cloak class="' . $esc($T['flyoutTitle']) . '">' . $label . '</li>';
        }

        foreach ($children as $child) {
            $html .= $renderItem($child, $childOrientation, $depth + 1, $ctx);
        }
        $html .= '</ul>';
    }

    // <li> : les groupes "flottants" (dropdown, flyout) se ferment au clic
    // extérieur et à Échap.
    $liAttrs = '';
    if ($hasChildren && $isDropdown) {
        $liAttrs = ' x-on:click.outside="close(\'' . $path . '\', false)" x-on:keydown.escape.stop="close(\'' . $path . '\', false); focusTrigger($el)"';
    } elseif ($hasChildren && $top) {
        $liAttrs = ' x-on:click.outside="closeFlyout(\'' . $path . '\')" x-on:keydown.escape.stop="closeFlyout(\'' . $path . '\'); focusTrigger($el)"';
    }

    // flex-shrink-0 : un item ne doit jamais être écrasé à 0 de hauteur.
    $liClass = $join('relative flex-shrink-0', $vertical ? 'w-full' : '', $item['wrapperClass']);

    return '<li class="' . $esc($liClass) . '"' . $liAttrs . $wrapperAttrs . '>' . $html . '</li>';
};

// ------------------------------------------------------------------
// État Alpine du <nav> : repli, masquage, flyout, sous-menus ouverts,
// badges (store), positionnement des menus flottants, clavier. nowdoc (pas
// d'interpolation du $nextTick JS) ; les valeurs PHP sont injectées par
// strtr() en JSON.
// ------------------------------------------------------------------
$badgeClasses = [
    'base' => $T['badge']['base'],
    'variants' => array_diff_key($T['badge'], ['base' => true]),
    'dotBase' => $T['dotBase'],
    'dots' => $T['dot'],
    'extra' => $classes['badge'] ?? '',
];

$xData = strtr(<<<'JS'
{
    mobileOpen: false,
    collapsed: __DEF_COLLAPSED__,
    hidden: __DEF_HIDDEN__,
    flyout: null,
    open: __OPEN__,
    accordion: __ACCORDION__,
    canCollapse: __CAN_COLLAPSE__,
    canHide: __CAN_HIDE__,
    persistOpen: __PERSIST_OPEN__,
    sig: __SIG__,
    badgeSeed: __BADGE_SEED__,
    badgeKids: __BADGE_KIDS__,
    aggregate: __AGGREGATE__,
    hideZero: __HIDE_ZERO__,
    bc: __BADGE_CLASSES__,
    rank: { danger: 5, warning: 4, info: 3, success: 2, 'default': 1, neutral: 0 },
    pollUrl: __POLL_URL__,
    pollEvery: __POLL_EVERY__,
    pollTimer: null,
    onVisible: null,
    init() {
        if (this.canCollapse) { this.collapsed = this.read(__KEY_COLLAPSED__, this.collapsed); }
        if (this.canHide) { this.hidden = this.read(__KEY_HIDDEN__, this.hidden); }
        var server = Object.assign({}, this.open);
        this.restoreOpen();
        this.open = this.single(this.open, server);
        this.store().seed(this.badgeSeed);
        this.startPolling();
        this.$nextTick(() => {
            this.fit();
            requestAnimationFrame(() => { this.fit(); this.revealCurrent(); });
        });
    },
    // Hauteur de la sidebar = espace réellement visible sous sa position
    // actuelle (tient compte d'un header au-dessus, de la barre d'adresse
    // mobile, du scroll de la page quand la sidebar est sticky).
    fitQueued: false,
    queueFit() {
        if (this.fitQueued) { return; }
        this.fitQueued = true;
        requestAnimationFrame(() => { this.fitQueued = false; this.fit(); });
    },
    fit() {
        var nav = this.$root;
        if (!nav.hasAttribute('data-nav-fit')) { return; }
        var vh = window.visualViewport ? window.visualViewport.height : window.innerHeight;
        var top = Math.max(0, nav.getBoundingClientRect().top);
        nav.style.height = Math.max(120, Math.floor(vh - top)) + 'px';
    },
    destroy() {
        if (this.pollTimer) { clearInterval(this.pollTimer); }
        if (this.onVisible) { document.removeEventListener('visibilitychange', this.onVisible); }
    },
    read(key, fallback) {
        try {
            var v = localStorage.getItem(key);
            return v === null ? fallback : v === '1';
        } catch (e) { return fallback; }
    },
    write(key, value) {
        try { localStorage.setItem(key, value ? '1' : '0'); } catch (e) {}
    },
    toggleCollapsed() {
        this.collapsed = !this.collapsed;
        this.flyout = null;
        this.write(__KEY_COLLAPSED__, this.collapsed);
        window.dispatchEvent(new CustomEvent('nav:collapse', { detail: { collapsed: this.collapsed } }));
        this.$nextTick(() => this.revealCurrent());
    },
    toggleHidden() {
        this.hidden = !this.hidden;
        this.flyout = null;
        if (this.hidden) { this.mobileOpen = false; }
        this.write(__KEY_HIDDEN__, this.hidden);
        window.dispatchEvent(new CustomEvent('nav:hide', { detail: { hidden: this.hidden } }));
    },
    // ---- Sous-menus : état partagé par chemin, mémorisé entre les pages ----
    restoreOpen() {
        if (!this.persistOpen) { return; }
        try {
            var raw = localStorage.getItem(__KEY_OPEN__);
            if (!raw) { return; }
            var saved = JSON.parse(raw);
            if (!saved || saved.sig !== this.sig || typeof saved.open !== 'object' || saved.open === null) { return; }
            var merged = {};
            for (var k in saved.open) { if (saved.open[k]) { merged[k] = true; } }
            // Ce que le serveur ouvre (page courante, open=true) reste toujours ouvert.
            for (var j in this.open) { if (this.open[j]) { merged[j] = true; } }
            this.open = merged;
        } catch (e) {}
    },
    saveOpen() {
        if (!this.persistOpen) { return; }
        try {
            var o = {};
            for (var k in this.open) { if (this.open[k]) { o[k] = true; } }
            localStorage.setItem(__KEY_OPEN__, JSON.stringify({ sig: this.sig, open: o }));
        } catch (e) {}
    },
    // Un seul groupe ouvert par parent : en cas de conflit (état mémorisé +
    // état serveur), on garde celui voulu par le serveur (page courante).
    single(map, pref) {
        if (!this.accordion) { return map; }
        var by = {}, out = {};
        for (var k in map) {
            if (!map[k]) { continue; }
            var p = this.parentOf(k);
            (by[p] = by[p] || []).push(k);
        }
        for (var g in by) {
            var keep = by[g].filter(function (x) { return pref[x]; });
            out[keep.length ? keep[0] : by[g][by[g].length - 1]] = true;
        }
        return out;
    },
    // Ramène l'item courant dans la zone visible du panneau défilant.
    revealCurrent() {
        if (this.collapsed) { return; }
        var el = this.$root.querySelector('[data-nav-panel] [aria-current="page"]');
        var panel = el ? el.closest('[data-nav-panel]') : null;
        if (!el || !panel || panel.offsetParent === null) { return; }
        var r = el.getBoundingClientRect();
        var p = panel.getBoundingClientRect();
        if (r.top < p.top || r.bottom > p.bottom) {
            panel.scrollTop += r.top - p.top - p.height / 3;
        }
    },
    // ---- Badges : lecture du store, agrégation, mise à jour distante ----
    store() { return Alpine.store('navBadges'); },
    resolve(key, seen) {
        var own = this.store().get(key);
        if (own) { return (this.hideZero && own.count === 0) ? null : own; }
        if (!this.aggregate) { return null; }
        var kids = this.badgeKids[key];
        if (!kids || !kids.length) { return null; }
        // Protection anti-cycle : une clé déjà visitée (enfant portant la même
        // clé que son parent, doublon de clé...) n'est jamais ré-explorée.
        seen = seen || [];
        if (seen.indexOf(key) !== -1) { return null; }
        seen = seen.concat([key]);
        var sum = 0, dot = false, variant = null, best = -1;
        for (var i = 0; i < kids.length; i++) {
            if (seen.indexOf(kids[i]) !== -1) { continue; }
            var b = this.resolve(kids[i], seen);
            if (!b) { continue; }
            if (b.count !== null) { sum += b.count; }
            else if (b.dot) { dot = true; }
            else { continue; }
            var r = this.rank[b.variant] !== undefined ? this.rank[b.variant] : 1;
            if (r > best) { best = r; variant = b.variant; }
        }
        if (variant === null) { return null; }
        if (sum > 0) { return { text: String(sum), count: sum, variant: variant, dot: false, title: null, max: 99, cls: '' }; }
        return dot ? { text: '', count: null, variant: variant, dot: true, title: null, max: 99, cls: '' } : null;
    },
    hasBadge(key) { return this.resolve(key) !== null; },
    badgeText(key) {
        var b = this.resolve(key);
        if (!b || b.dot) { return ''; }
        return (b.count !== null && b.max !== null && b.count > b.max) ? b.max + '+' : b.text;
    },
    badgeTitle(key) {
        var b = this.resolve(key);
        return b && b.title ? b.title : null;
    },
    badgeClass(key) {
        var b = this.resolve(key);
        if (!b) { return ''; }
        var c = this.bc;
        return b.dot
            ? [c.dotBase, c.dots[b.variant] || c.dots['default'], b.cls, c.extra].join(' ')
            : [c.base, c.variants[b.variant] || c.variants['default'], b.cls, c.extra].join(' ');
    },
    collapsedDotClass(key) {
        var b = this.resolve(key);
        return b ? (this.bc.dots[b.variant] || this.bc.dots['default']) : '';
    },
    startPolling() {
        if (!this.pollUrl) { return; }
        this.tick();
        this.pollTimer = setInterval(() => this.tick(), this.pollEvery);
        this.onVisible = () => { if (!document.hidden) { this.tick(); } };
        document.addEventListener('visibilitychange', this.onVisible);
    },
    tick() {
        if (document.hidden) { return; }
        fetch(this.pollUrl, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
            .then((r) => (r.ok ? r.json() : null))
            .then((d) => { if (d && typeof d === 'object') { this.store().setMany(d); } })
            .catch(() => {});
    },
    // ---- Positionnement des menus flottants (toujours dans la fenêtre) ----
    place(path) {
        this.$nextTick(() => {
            var m = 8;
            var trigger = this.$root.querySelector('[data-nav-trigger][data-nav-path="' + path + '"]');
            if (!trigger) { return; }
            var lists = this.$root.querySelectorAll('[data-nav-parent="' + path + '"]');
            Array.prototype.forEach.call(lists, (ul) => {
                if (ul.offsetParent === null && getComputedStyle(ul).position !== 'fixed') { return; }
                if (ul.hasAttribute('data-nav-flyout') && this.collapsed) {
                    // Flyout de sidebar repliée : à droite du déclencheur, calé dans la hauteur de l'écran.
                    var r = trigger.getBoundingClientRect();
                    var vh = window.innerHeight;
                    ul.style.maxHeight = '';
                    var h = ul.offsetHeight;
                    var top = Math.max(m, Math.min(r.top, vh - h - m));
                    ul.style.left = (r.right + 12) + 'px';
                    ul.style.top = top + 'px';
                    // Hauteur max = espace restant sous le flyout : il défile au lieu de dépasser.
                    ul.style.maxHeight = (vh - top - m) + 'px';
                } else if (ul.hasAttribute('data-nav-dropdown')) {
                    // Dropdown de barre : bascule à droite s'il dépasse de la fenêtre.
                    ul.style.left = '';
                    ul.style.right = '';
                    var b = ul.getBoundingClientRect();
                    if (b.right > window.innerWidth - m) {
                        ul.style.left = 'auto';
                        ul.style.right = '0';
                    }
                }
            });
        });
    },
    placeTip(el) {
        if (!this.collapsed) { return; }
        var tip = el.querySelector(':scope > [role="tooltip"]');
        if (!tip) { return; }
        var r = el.getBoundingClientRect();
        tip.style.left = (r.right + 12) + 'px';
        tip.style.top = (r.top + r.height / 2) + 'px';
    },
    // ---- Menus ----
    parentOf(path) {
        return path.indexOf('-') === -1 ? '' : path.slice(0, path.lastIndexOf('-'));
    },
    isOpen(path, top) {
        return top && this.collapsed ? this.flyout === path : !!this.open[path];
    },
    openMenu(path, top) {
        if (top && this.collapsed) { this.flyout = path; this.place(path); return; }
        if (this.accordion) {
            var parent = this.parentOf(path);
            for (var k in this.open) {
                if (k !== path && this.parentOf(k) === parent) { this.open[k] = false; }
            }
        }
        this.open[path] = true;
        this.saveOpen();
        this.place(path);
        if (this.collapsed && this.flyout) { this.place(this.flyout); }
    },
    close(path, top) {
        if (top && this.collapsed) {
            if (this.flyout === path) { this.flyout = null; }
            return;
        }
        this.open[path] = false;
        this.saveOpen();
        if (this.collapsed && this.flyout) { this.place(this.flyout); }
    },
    closeFlyout(path) {
        if (this.collapsed && this.flyout === path) { this.flyout = null; }
    },
    toggle(path, top) {
        if (this.isOpen(path, top)) { this.close(path, top); } else { this.openMenu(path, top); }
    },
    focusTrigger(li) {
        var t = li.querySelector(':scope > [data-nav-trigger]');
        if (t) { t.focus(); }
    },
    focusFirstChild(trigger) {
        this.$nextTick(() => {
            var ul = trigger.parentElement.querySelector(':scope > [data-nav-list]');
            var first = ul && ul.querySelector(':scope > li > [data-nav-item]');
            if (first) { first.focus(); }
        });
    },
    onKeydown(e) {
        var el = e.target.closest('[data-nav-item]');
        if (!el) { return; }
        var list = el.closest('[data-nav-list]');
        if (!list) { return; }
        var horizontal = list.getAttribute('data-nav-orientation') === 'horizontal';
        var items = Array.prototype.filter.call(
            list.querySelectorAll(':scope > li > [data-nav-item]'),
            function (n) { return n.getAttribute('aria-disabled') !== 'true'; }
        );
        var i = items.indexOf(el);
        if (i === -1) { return; }
        var k = e.key;
        var target = null;
        if (k === (horizontal ? 'ArrowRight' : 'ArrowDown')) { target = items[(i + 1) % items.length]; }
        else if (k === (horizontal ? 'ArrowLeft' : 'ArrowUp')) { target = items[(i - 1 + items.length) % items.length]; }
        else if (k === 'Home') { target = items[0]; }
        else if (k === 'End') { target = items[items.length - 1]; }
        else if (el.hasAttribute('data-nav-trigger') && k === (horizontal ? 'ArrowDown' : 'ArrowRight')) {
            e.preventDefault();
            this.openMenu(el.getAttribute('data-nav-path'), el.hasAttribute('data-nav-top'));
            this.focusFirstChild(el);
            return;
        }
        else if (k === 'ArrowLeft' && !horizontal && list.hasAttribute('data-nav-parent')) {
            var trigger = list.parentElement.querySelector(':scope > [data-nav-trigger]');
            if (trigger) {
                e.preventDefault();
                this.close(trigger.getAttribute('data-nav-path'), trigger.hasAttribute('data-nav-top'));
                trigger.focus();
            }
            return;
        }
        if (target) { e.preventDefault(); target.focus(); }
    }
}
JS, [
    '__DEF_COLLAPSED__' => $defaultCollapsed ? 'true' : 'false',
    '__DEF_HIDDEN__' => $defaultHidden ? 'true' : 'false',
    '__OPEN__' => (string) json_encode((object) $openMap),
    '__ACCORDION__' => $accordion ? 'true' : 'false',
    '__CAN_COLLAPSE__' => $sidebarCollapsible ? 'true' : 'false',
    '__CAN_HIDE__' => $hideable ? 'true' : 'false',
    '__PERSIST_OPEN__' => $persistOpen ? 'true' : 'false',
    '__SIG__' => (string) json_encode((string) $signature),
    '__BADGE_SEED__' => (string) json_encode((object) $badgeSeed, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    '__BADGE_KIDS__' => (string) json_encode((object) $badgeKids, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    '__AGGREGATE__' => $aggregate ? 'true' : 'false',
    '__HIDE_ZERO__' => $hideZero ? 'true' : 'false',
    '__BADGE_CLASSES__' => (string) json_encode($badgeClasses, JSON_UNESCAPED_SLASHES),
    '__POLL_URL__' => (string) json_encode($badgesUrl, JSON_UNESCAPED_SLASHES),
    '__POLL_EVERY__' => (string) (max(5, (int) $badgesInterval) * 1000),
    '__KEY_COLLAPSED__' => (string) json_encode('nav:' . $id . ':collapsed'),
    '__KEY_HIDDEN__' => (string) json_encode('nav:' . $id . ':hidden'),
    '__KEY_OPEN__' => (string) json_encode('nav:' . $id . ':open'),
]);

// ------------------------------------------------------------------
// Attributs du <nav> et zones dérivées.
// ------------------------------------------------------------------
$rootClass = $join(
    $isSidebar ? $T['root']['sidebar'] : ($isVertical ? $T['root']['vertical'] : $T['root']['bar']),
    $classes['root'] ?? '',
    $extraClass
);

// Un resize ferme les menus flottants (positions fixed calculées en JS).
$rootAttrs = ' x-on:resize.window.debounce.150ms="flyout = null"';
if ($isSidebar) {
    // Largeur initiale posée côté serveur (pas de saut de mise en page avant
    // qu'Alpine ne démarre), puis pilotée par l'état replié/masqué.
    $rootAttrs .= ' data-nav-fit'
        . ' x-on:resize.window="queueFit()" x-on:scroll.window.passive="queueFit()" x-on:load.window="queueFit()"'
        . ' style="' . $esc($rootStyle) . '"'
        . ' x-bind:style="{ width: hidden ? \'0px\' : (collapsed ? ' . $js($collapsedWidth) . ' : ' . $js($width) . ') }"'
        . ' x-bind:class="{ \'border-r-0\': hidden }"'
        . ' x-bind:data-nav-collapsed="collapsed ? \'true\' : \'false\'"'
        . ' x-bind:data-nav-hidden="hidden ? \'true\' : \'false\'"';
} elseif ($rootStyle !== '') {
    $rootAttrs .= ' style="' . $esc($rootStyle) . '"';
}
if ($rootAttributes !== '') {
    $rootAttrs .= ' ' . $rootAttributes;
}

$hasBrand = $hasSlot('brand');
$hasEnd = $hasSlot('end');
$showSidebarHeader = $isSidebar && ($hasBrand || $sidebarCollapsible || $hideable);
$panelNeeded = !$useCustomContent && ($isVertical || $collapsible);
$verticalCtx = $isVertical ? 'v' : 'm';
$panelId = $id . ($isVertical ? '-panel' : '-mobile-panel');
$itemsList = $classes['list'] ?? '';

// Panneau défilant : SEULE zone qui scrolle dans la sidebar / le menu vertical.
// Le panneau mobile de la barre est borné à la fenêtre et défile aussi.
$panelClass = $isSidebar
    ? $join('min-h-0 flex-1 overflow-y-auto overflow-x-hidden overscroll-contain p-2', $T['scroll'])
    : ($isVertical
        ? $join('min-h-0 flex-1 overflow-y-auto overflow-x-hidden overscroll-contain px-4 py-3', $T['scroll'])
        : $join('max-h-[calc(100dvh-4rem)] overflow-y-auto overscroll-contain border-t px-4 py-3 md:hidden', $T['divider'], $T['scroll']));
$panelAttrs = $isSidebar
    ? ' x-on:scroll.passive="flyout = null"'
    : ($isVertical ? '' : ' x-show="mobileOpen" x-cloak style="display:none" ' . $txAccordion);
?>

{!! '
<script>' . $storeScript . '</script>' !!}

<nav x-data="{!! $esc($xData) !!}" @if ($isSidebar) x-cloak @endif
    x-on:keydown="onKeydown($event)" id="{{ $id }}" aria-label="{{ $labels['nav'] }}"
    class="{{ $rootClass }}" {!! $rootAttrs !!}>
    @if ($hideable)
    <button type="button" x-on:click="toggleHidden()" x-show="hidden" x-cloak aria-label="{{ $labels['show'] }}"
        x-bind:aria-expanded="hidden ? 'false' : 'true'" aria-controls="{{ $id }}" class="{{ $T['showButton'] }}">
        {!! $iconPanelOpen !!}
    </button>
    @endif

    @if ($isSidebar)
    <!-- Wrapper de masquage total : "invisible" retire aussi les éléments de
         l'ordre de tabulation. Hauteur = celle du <nav> (fixe) ; pas
         d'overflow-hidden hors de l'état masqué. -->
    <div class="flex h-full min-h-0 w-full flex-col" x-bind:class="{ 'invisible overflow-hidden': hidden }"
        x-bind:aria-hidden="hidden ? 'true' : 'false'" x-bind:inert="hidden">
        @endif

        @if ($showSidebarHeader)
        <div class="flex flex-shrink-0 items-center gap-1 border-b py-3 {{ $T['divider'] }}"
            x-bind:class="collapsed ? 'flex-col px-2' : 'px-4'">
            @if ($hasBrand)
            <div class="flex min-w-0 flex-1 items-center overflow-hidden"
                x-bind:class="collapsed ? 'w-full justify-center' : ''">
                {!! $getSlot('brand') !!}
            </div>
            @endif

            @if ($sidebarCollapsible)
            <button type="button" x-on:click="toggleCollapsed()" x-bind:aria-expanded="collapsed ? 'false' : 'true'"
                aria-controls="{{ $id }}"
                x-bind:aria-label="collapsed ? {!! $js($labels['expand']) !!} : {!! $js($labels['collapse']) !!}"
                class="ml-auto {{ $T['iconButton'] }}">
                {!! $iconPanelCollapse !!}
            </button>
            @endif

            @if ($hideable)
            <button type="button" x-on:click="toggleHidden()" aria-label="{{ $labels['hide'] }}"
                x-bind:aria-expanded="hidden ? 'false' : 'true'" aria-controls="{{ $id }}" x-show="!collapsed" x-cloak
                class="{{ $T['iconButton'] }}">
                {!! $iconPanelClose !!}
            </button>
            @endif
        </div>
        @endif

        @if (!$isSidebar)
        <div class="flex flex-shrink-0 items-center justify-between px-4 {{ $py }}">
            @if ($hasBrand)
            <div class="mr-6 flex items-center">
                {!! $getSlot('brand') !!}
            </div>
            @endif

            @if ($useCustomContent)
            <div class="flex min-w-0 flex-1 items-center {{ $isVertical ? 'flex-col items-stretch' : $gap }}">
                {!! $getSlot('slot') !!}
            </div>
            @endif

            @if (!$useCustomContent && !$isVertical)
            <div class="hidden min-w-0 flex-1 items-center {{ $gap }} md:flex">
                <ul data-nav-list data-nav-orientation="horizontal"
                    class="flex min-w-0 flex-row flex-wrap items-center {{ $gap }} {{ $itemsList }}">
                    @foreach ($items as $item)
                    {!! $renderItem($item, 'horizontal', 0, 'd') !!}
                    @endforeach
                </ul>

                @if ($hasEnd)
                <div class="ml-auto flex flex-shrink-0 items-center gap-3 {{ $classes['end'] ?? '' }}">
                    {!! $getSlot('end') !!}
                </div>
                @endif
            </div>
            @endif

            @if (!$useCustomContent && !$isVertical && $collapsible)
            <button type="button" x-on:click="mobileOpen = !mobileOpen"
                x-bind:aria-expanded="mobileOpen ? 'true' : 'false'" aria-controls="{{ $panelId }}"
                x-bind:aria-label="mobileOpen ? {!! $js($labels['close_menu']) !!} : {!! $js($labels['open_menu']) !!}"
                class="{{ $T['burger'] }}">
                <svg x-show="!mobileOpen" class="h-6 w-6" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"
                    fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round"
                        d="M3.75 6.75h16.5M3.75 12h16.5M3.75 17.25h16.5" />
                </svg>
                <svg x-show="mobileOpen" x-cloak class="h-6 w-6" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"
                    fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>
            @endif
        </div>
        @endif

        @if ($isSidebar && $useCustomContent)
        <div class="flex min-h-0 flex-1 flex-col gap-1 overflow-y-auto overscroll-contain p-2 {{ $T['scroll'] }}">
            {!! $getSlot('slot') !!}
        </div>
        @endif

        @if ($panelNeeded)
        <div id="{{ $panelId }}" data-nav-panel class="{{ $panelClass }}" {!! $panelAttrs !!}>
            <ul data-nav-list data-nav-orientation="vertical" class="flex flex-col gap-1 {{ $itemsList }}">
                @foreach ($items as $item)
                {!! $renderItem($item, 'vertical', 0, $verticalCtx) !!}
                @endforeach
            </ul>

            @if ($hasEnd && !$isVertical)
            <div class="mt-3 flex flex-col gap-2 border-t pt-3 {{ $T['divider'] }} {{ $classes['end'] ?? '' }}">
                {!! $getSlot('end') !!}
            </div>
            @endif
        </div>
        @endif

        @if ($hasEnd && $isVertical && !$useCustomContent)
        <!-- Actions épinglées en bas (hors zone défilante). -->
        <div class="mt-auto flex flex-shrink-0 flex-col gap-2 border-t p-3 {{ $T['divider'] }} {{ $classes['end'] ?? '' }}"
            x-show="!collapsed" x-cloak>
            {!! $getSlot('end') !!}
        </div>
        @endif

        @if ($isSidebar)
    </div>
    @endif
</nav>