<?php
/**
 * Composant Tabs
 *
 * @param array  $components     Onglets normalisés par Tabs::extractTabsFromSlots() :
 *                               label, content (HTML), icon (HTML Svg déjà rendu),
 *                               iconPosition, badge, badgeClass, tabBtnAction, disabled
 * @param int    $active         Index de l'onglet actif par défaut
 * @param string $variant        'default' (segmenté) | 'pills' | 'underline' | 'soft' | 'outline'
 *                               | 'boxed' (onglets "dossier") | 'minimal' | 'vertical' (liste à gauche)
 * @param string $size           'sm' | 'md' | 'lg'
 * @param string $iconPosition   'left' | 'right'
 * @param bool   $fullWidth      Les onglets se partagent toute la largeur
 * @param bool   $sticky         Fixe la liste d'onglets pendant le défilement
 * @param string $stickyPosition 'top' | 'bottom'
 * @param string $stickyOffset   Décalage CSS depuis ce bord (ex: '4rem')
 * @param string $panelClass     Classes ajoutées à chaque panneau
 * @param string $id             Identifiant du groupe : sert d'adresse dans le store Alpine `tabs`
 *
 * Store Alpine `tabs` (voir Tabs::storeScript()) : permet de modifier de n'importe
 * où, par id de groupe + index ou clé d'onglet (attribut `key` du slot) :
 *   Alpine.store('tabs').setBadge('orders', 'pending', 5)
 *   Alpine.store('tabs').setIcon('orders', 0, '<svg>...</svg>')
 *   Alpine.store('tabs').setContent('orders', 'history', '<p>...</p>')
 *   Alpine.store('tabs').loadContent('orders', 'history', '/orders/history')
 */
$components = $components ?? [];
$active = (int) ($active ?? 0);
$allowedVariants = ['default', 'pills', 'underline', 'soft', 'outline', 'boxed', 'minimal', 'vertical'];
$variant = in_array($variant ?? 'default', $allowedVariants, true) ? $variant : 'default';
$isVertical = $variant === 'vertical';
$uid = $id ?? ('tabs-' . bin2hex(random_bytes(4)));
$fullWidth = !$isVertical && (bool) ($fullWidth ?? false); // sans objet en vertical
$iconPosition = ($iconPosition ?? 'left') === 'right' ? 'right' : 'left';
$panelClass = (string) ($panelClass ?? '');

$sticky = (bool) ($sticky ?? false);
$stickyPosition = in_array($stickyPosition ?? 'top', ['top', 'bottom'], true) ? $stickyPosition : 'top';
$stickyOffset = $stickyOffset ?? '0';

// Classes Tailwind écrites en entier pour être détectées par le scanner.
$base = 'relative inline-flex shrink-0 cursor-pointer items-center justify-center whitespace-nowrap font-medium '
    . 'transition-colors duration-150 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset '
    . 'focus-visible:ring-indigo-500 disabled:pointer-events-none disabled:opacity-50';

$sizes = [
    'sm' => 'gap-1.5 px-3 py-1.5 text-xs',
    'md' => 'gap-2 px-4 py-2 text-sm',
    'lg' => 'gap-2.5 px-5 py-2.5 text-base',
];
$sizeClass = $sizes[$size ?? 'md'] ?? $sizes['md'];

$variants = [
    // Segmenté : une "gouttière" grise, l'onglet actif ressort en carte.
    'default' => [
        'list' => 'flex gap-1 rounded-xl bg-slate-100 p-1 dark:bg-slate-800',
        'trigger' => 'rounded-lg',
        'active' => 'bg-white text-slate-900 shadow-sm dark:bg-slate-700 dark:text-white',
        'inactive' => 'text-slate-600 hover:text-slate-900 dark:text-slate-300 dark:hover:text-white',
    ],
    // Pastilles pleines, même langage visuel que Button "primary".
    'pills' => [
        'list' => 'flex gap-2',
        'trigger' => 'rounded-lg',
        'active' => 'bg-indigo-600 text-white shadow-sm dark:bg-indigo-500',
        'inactive' => 'text-slate-600 hover:bg-slate-100 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-white',
    ],
    // Soulignement classique.
    'underline' => [
        'list' => 'flex gap-2 border-b border-slate-200 dark:border-slate-700',
        'trigger' => '-mb-px rounded-t-lg border-b-2',
        'active' => 'border-indigo-600 text-indigo-600 dark:border-indigo-400 dark:text-indigo-400',
        'inactive' => 'border-transparent text-slate-600 hover:border-slate-300 hover:text-slate-900 dark:text-slate-300 dark:hover:border-slate-500 dark:hover:text-white',
    ],
    // Teinté : fond indigo clair, même langage que Button "indigo".
    'soft' => [
        'list' => 'flex gap-2',
        'trigger' => 'rounded-lg',
        'active' => 'bg-indigo-50 text-indigo-700 dark:bg-indigo-500/10 dark:text-indigo-400',
        'inactive' => 'text-slate-600 hover:bg-slate-100 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-white',
    ],
    // Contour : même langage que Button "outline".
    'outline' => [
        'list' => 'flex gap-2',
        'trigger' => 'rounded-lg border',
        'active' => 'border-indigo-500 text-indigo-700 dark:border-indigo-400 dark:text-indigo-400',
        'inactive' => 'border-slate-300 text-slate-600 hover:bg-slate-50 hover:text-slate-900 dark:border-slate-600 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-white',
    ],
    // Dossier : l'onglet actif "fusionne" avec le panneau en dessous.
    'boxed' => [
        'list' => 'flex gap-1 border-b border-slate-200 dark:border-slate-700',
        'trigger' => '-mb-px rounded-t-lg border border-b-0',
        'active' => 'border-slate-200 bg-white text-indigo-600 after:absolute after:inset-x-0 after:-bottom-px after:h-px after:bg-white dark:border-slate-700 dark:bg-slate-900 dark:text-indigo-400 dark:after:bg-slate-900',
        'inactive' => 'border-transparent text-slate-600 hover:bg-slate-50 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-white',
    ],
    // Minimal : texte seul, seule la couleur change.
    'minimal' => [
        'list' => 'flex gap-2',
        'trigger' => 'rounded-md',
        'active' => 'text-indigo-600 dark:text-indigo-400',
        'inactive' => 'text-slate-500 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white',
    ],
    // Vertical : liste à gauche, panneaux à droite, barre indigo sur l'actif.
    'vertical' => [
        'list' => 'flex flex-col gap-1 border-l border-slate-200 dark:border-slate-700',
        'trigger' => 'w-full -ml-px justify-start rounded-r-lg border-l-2 text-left',
        'active' => 'border-indigo-600 bg-indigo-50 text-indigo-700 dark:border-indigo-400 dark:bg-indigo-500/10 dark:text-indigo-400',
        'inactive' => 'border-transparent text-slate-600 hover:border-slate-300 hover:bg-slate-50 hover:text-slate-900 dark:text-slate-300 dark:hover:border-slate-500 dark:hover:bg-slate-800 dark:hover:text-white',
        'root' => 'flex gap-6',
        'wrap' => 'shrink-0 self-start',
        'panels' => 'min-w-0 flex-1',
    ],
];
$v = $variants[$variant];
$wrapClass = $v['wrap'] ?? 'overflow-x-auto [scrollbar-width:none]';

$listClass = $v['list'] . ($isVertical ? '' : ($fullWidth ? ' w-full' : ' w-max min-w-full sm:min-w-0'));
$triggerClass = "$base {$v['trigger']} $sizeClass" . ($fullWidth ? ' flex-1' : '');

$defaultBadge = 'inline-flex min-w-5 items-center justify-center rounded-full bg-slate-200 px-1.5 py-0.5 text-xs font-semibold '
    . 'leading-none text-slate-700 dark:bg-slate-600 dark:text-slate-100';

// Sécurise l'index actif si l'onglet est désactivé ou hors bornes
if (!isset($components[$active]) || !empty($components[$active]['disabled'])) {
    foreach ($components as $i => $t) {
        if (empty($t['disabled'])) {
            $active = $i;
            break;
        }
    }
}

$rootAttrs = $renderAttributes($attributes ?? [], [
    'active', 'variant', 'size', 'iconPosition', 'fullWidth', 'panelClass',
    'sticky', 'stickyPosition', 'stickyOffset', 'id',
]);
$rootClass = $mergeClasses($attributes ?? [], 'tabs', $v['root'] ?? '', $class ?? '');

// État initial transmis au store Alpine (lu par init() du x-data).
$meta = [
    'active' => $active,
    'tabs' => array_map(static fn(array $t): array => [
        'key' => isset($t['key']) && $t['key'] !== '' ? (string) $t['key'] : null,
        'label' => (string) ($t['label'] ?? ''),
        'badge' => isset($t['badge']) && $t['badge'] !== '' ? (string) $t['badge'] : null,
        'disabled' => !empty($t['disabled']),
    ], array_values($components)),
];
$metaJson = json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?: '{}';
?>
{!! $storeScript ?? '' !!}
<div x-data="{
        uid: '',
        init() {
            this.uid = this.$el.id;
            Alpine.store('tabs').register(this.uid, JSON.parse(this.$el.dataset.tabsMeta));
        },
        destroy() { Alpine.store('tabs').unregister(this.uid); },
        get g() { return Alpine.store('tabs').groups[this.uid]; },
        get activeTab() { return this.g ? this.g.active : 0; },
        tab(index) { return this.g.tabs[index]; },
        setTab(index) { Alpine.store('tabs').activate(this.uid, index); },
        move(event, step) {
            const tabs = Array.from(this.$refs.list.querySelectorAll('[role=tab]:not([disabled])'));
            const i = tabs.indexOf(event.target);
            if (i < 0) return;
            const next = step === 'first' ? tabs[0]
                : step === 'last' ? tabs[tabs.length - 1]
                : tabs[(i + step + tabs.length) % tabs.length];
            next.focus();
            next.click();
        }
    }"
    class="{{ $rootClass }}" id="{{ $uid }}" data-tabs-meta="{{ $metaJson }}" {!! $rootAttrs !!}>

    <div class="{{ $sticky ? 'sticky z-20 bg-white/90 backdrop-blur dark:bg-slate-900/90 ' : '' }}{{ $wrapClass }}"
        @if ($sticky) style="{{ $stickyPosition }}: {{ $stickyOffset }};" @endif>
        <ul x-ref="list" class="tabs-list {{ $listClass }}" role="tablist">
            @foreach ($components as $index => $tab)
                <?php
                $disabled = !empty($tab['disabled']);
                $icon = (string) ($tab['icon'] ?? '');
                $pos = $tab['iconPosition'] ?? $iconPosition;
                $hasBadge = isset($tab['badge']) && $tab['badge'] !== '';
                $badgeClass = trim((string) ($tab['badgeClass'] ?? '')) ?: $defaultBadge;

                // Icône : version serveur (Svg) + emplacement piloté par le store (x-html).
                $iconBlock = ($icon !== '' ? '<span class="contents" x-show="tab(' . $index . ').icon === null">' . $icon . '</span>' : '')
                    . '<span class="contents" x-cloak x-show="tab(' . $index . ').icon !== null" x-html="tab(' . $index . ').icon"></span>';
                ?>
                <li class="tabs-item {{ $fullWidth ? 'flex flex-1' : '' }}" role="none">
                    <button type="button" id="{{ $uid }}-tab-{{ $index }}"
                        class="{{ $triggerClass }}{{ $fullWidth ? ' w-full' : '' }}" role="tab"
                        {{ $disabled ? 'disabled aria-disabled="true"' : '' }}
                        aria-controls="{{ $uid }}-panel-{{ $index }}"
                        x-bind:disabled="tab({{ $index }}).disabled"
                        x-bind:aria-disabled="tab({{ $index }}).disabled.toString()"
                        x-bind:aria-selected="(activeTab === {{ $index }}).toString()"
                        x-bind:tabindex="activeTab === {{ $index }} ? 0 : -1"
                        x-bind:class="activeTab === {{ $index }} ? '{{ $v['active'] }}' : '{{ $v['inactive'] }}'"
                        @click="setTab({{ $index }}); {{ $tab['tabBtnAction'] ?? '' }}"
                        @keydown.right.prevent="move($event, 1)" @keydown.left.prevent="move($event, -1)"
                        @keydown.home.prevent="move($event, 'first')" @keydown.end.prevent="move($event, 'last')">
                        @if ($pos === 'left') {!! $iconBlock !!} @endif
                        <span x-text="tab({{ $index }}).label">{{ $tab['label'] ?? '' }}</span>
                        @if ($pos === 'right') {!! $iconBlock !!} @endif
                        <span class="badge {{ $badgeClass }}" x-show="tab({{ $index }}).badge !== null"
                            x-text="tab({{ $index }}).badge" @if (!$hasBadge) x-cloak @endif>{{ $hasBadge ? (string) $tab['badge'] : '' }}</span>
                    </button>
                </li>
            @endforeach
        </ul>
    </div>

    <div class="tabs-panels {{ $v['panels'] ?? '' }}">
        @foreach ($components as $index => $tab)
            <div id="{{ $uid }}-panel-{{ $index }}"
                class="tabs-panel rounded-lg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 {{ $panelClass }}"
                role="tabpanel" tabindex="0" aria-labelledby="{{ $uid }}-tab-{{ $index }}"
                x-show="activeTab === {{ $index }}" x-cloak
                x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0"
                x-transition:enter-end="opacity-100">
                <div x-show="tab({{ $index }}).content === null">{!! $tab['content'] ?? '' !!}</div>
                <div x-cloak x-show="tab({{ $index }}).content !== null" x-html="tab({{ $index }}).content"></div>
            </div>
        @endforeach
    </div>
</div>