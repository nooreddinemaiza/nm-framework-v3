<?php
// Variables fournies par Table::getViewData() : voir le docblock de Table.php.
$slotsHtml = $slotsHtml ?? [];
$cellSlots = $cellSlots ?? [];
$classes = is_array($classes ?? null) ? $classes : [];
$labels = $labels ?? [];
$selectable = (bool) ($selectable ?? false);
$searchable = (bool) ($searchable ?? false);
$columnToggle = (bool) ($columnToggle ?? false);
$densityToggle = (bool) ($densityToggle ?? false);
$exportable = (bool) ($exportable ?? false);
$hasFilterable = (bool) ($hasFilterable ?? false);
$hasToolbar = (bool) ($hasToolbar ?? false);
$paginated = (bool) ($paginated ?? false);
$striped = (bool) ($striped ?? true);
$hover = (bool) ($hover ?? true);
$bordered = (bool) ($bordered ?? false);
$stickyHeader = (bool) ($stickyHeader ?? false);
$maxHeight = $maxHeight ?? null;
$caption = $caption ?? null;
$variant = $variant ?? 'card';
$rowClickable = (bool) ($config['rowClickable'] ?? false);

// Responsive : `stack` = sous le breakpoint, chaque ligne devient une carte.
$stack = (bool) ($stack ?? false);
$stackMaxWidth = is_string($stackMaxWidth ?? null) ? $stackMaxWidth : '767.98px';
$sortableAny = (bool) ($sortableAny ?? false);

// Délégation : le debounce vient de la config PHP (searchDebounce), jamais du JS.
$remoteCfg = is_array($config['remote'] ?? null) ? $config['remote'] : [];
$isRemoteFeature = static fn(string $feature): bool => !empty($config['store'])
    && (!empty($remoteCfg[$feature]) || !empty($remoteCfg['query']));
$searchDebounceMs = $isRemoteFeature('search') ? (int) ($config['searchDebounce'] ?? 300) : 200;
$filterDebounceMs = $isRemoteFeature('filter') ? (int) ($config['searchDebounce'] ?? 300) : 200;

// Classe de zone personnalisable (classes['zone']) ajoutée à une base.
$cls = static fn(string $zone, string $base = ''): string => trim($base . ' ' . ($classes[$zone] ?? ''));

// Les classes Tailwind sont écrites en toutes lettres (jamais assemblées).
$btn = 'inline-flex h-9 items-center gap-1.5 rounded-md border border-slate-300 bg-white px-3 text-sm font-medium text-slate-700 shadow-sm transition-colors hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700';
$field = 'h-9 rounded-md border border-slate-300 bg-white px-3 text-sm text-slate-900 shadow-sm placeholder:text-slate-400 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/30 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-100 dark:placeholder:text-slate-500';
$checkbox = 'h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 dark:border-slate-600 dark:bg-slate-800';
$pageBtn = 'inline-flex h-8 min-w-[2rem] items-center justify-center rounded-md px-2 text-sm font-medium text-slate-600 transition-colors hover:bg-slate-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 disabled:cursor-not-allowed disabled:opacity-40 dark:text-slate-300 dark:hover:bg-slate-800';

$rootClass = $cls('root', trim('w-full ' . ($extraClass ?? '')));
$shellClass = $cls('shell', $variant === 'card'
    ? 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-900'
    : 'bg-transparent');
$toolbarClass = $cls('toolbar', 'flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 p-3 dark:border-slate-700');
$actionsClass = $cls('actions', 'flex flex-wrap items-center gap-2');
$bulkClass = $cls('bulk', 'flex flex-wrap items-center gap-3 border-b border-indigo-200 bg-indigo-50 px-4 py-2 text-sm text-indigo-900 dark:border-indigo-500/30 dark:bg-indigo-500/10 dark:text-indigo-200');
$captionClass = $cls('caption', 'px-4 py-2 text-left text-sm text-slate-500 dark:text-slate-400');
$tableClass = $cls('table', 'min-w-full border-collapse text-left text-sm text-slate-700 dark:text-slate-200' . ($stack ? ' ct-table' : ''));
$theadClass = $cls('thead', 'bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-500 dark:bg-slate-800/60 dark:text-slate-400' . ($stickyHeader ? ' sticky top-0 z-10' : ''));
$thClass = $cls('th', $bordered ? 'border border-slate-200 dark:border-slate-700' : 'border-b border-slate-200 dark:border-slate-700');
$trClass = $cls('tr', 'transition-colors' . ($stack ? ' ct-tr' : ''));
$tdClass = $cls('td', ($bordered ? 'border border-slate-200 dark:border-slate-700' : 'border-b border-slate-100 dark:border-slate-800') . ($stack ? ' ct-td' : ''));
$tfootClass = $cls('tfoot', 'bg-slate-50 font-medium dark:bg-slate-800/60');
$footerClass = $cls('footer', 'flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 p-3 text-sm text-slate-600 dark:border-slate-700 dark:text-slate-300');

$scrollClass = ($stickyHeader || $maxHeight) ? 'overflow-auto overscroll-x-contain' : 'overflow-x-auto overscroll-x-contain';
$scrollStyle = $maxHeight ? 'max-height:' . $maxHeight : '';

$showFooter = $paginated || isset($slotsHtml['footer']) || isset($slotsHtml['pagination']);

// Configuration JSON pour Alpine : échappée pour un attribut HTML entre guillemets.
$configJson = json_encode(
    $config,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR
) ?: '{}';
$configAttr = htmlspecialchars($configJson, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

// Slots par colonne : condition JS (échappée pour un attribut) + contenu de confiance.
$cellSlotDefs = [];
foreach ($cellSlots as $cellKey => $cellHtml) {
    $cellSlotDefs[] = [
        'cond' => htmlspecialchars('col.key === ' . json_encode((string) $cellKey, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS), ENT_QUOTES, 'UTF-8'),
        'html' => $cellHtml,
    ];
}

// CSS du mode « cartes » : scopé à CE tableau (sélecteur par id), indépendant de Tailwind.
// Le « @ » est construit par chr(64) : le moteur de vues ne doit pas y voir une directive.
$stackCss = '';
if ($stack) {
    $stackCss = str_replace(
        ['%R%', '%W%', '%AT%'],
        ['[id="' . $id . '"]', $stackMaxWidth, chr(64)],
        <<<'CSS'
%R% .ct-label,%R% .ct-toggle,%R% .ct-mobilebar{display:none}
%AT%media (max-width:%W%){
%R% .ct-table,%R% .ct-table>tbody{display:block}
%R% .ct-table>thead{display:none}
%R% .ct-tr{display:block;margin:.75rem;border:1px solid rgb(148 163 184 / .35);border-radius:.5rem;overflow:hidden}
%R% .ct-td{display:flex;align-items:flex-start;justify-content:space-between;gap:.75rem;width:auto !important;max-width:none;white-space:normal;overflow:visible;text-overflow:clip}
%R% .ct-label{display:block;flex:none;max-width:45%;padding-top:.15rem;font-size:.75rem;font-weight:600;letter-spacing:.03em;text-transform:uppercase;opacity:.65}
%R% .ct-value{min-width:0;margin-left:auto;text-align:right;overflow-wrap:anywhere}
%R% .ct-title{display:block;font-size:1rem;font-weight:600}
%R% .ct-title .ct-label,%R% .ct-nolabel .ct-label{display:none}
%R% .ct-title .ct-value,%R% .ct-nolabel .ct-value{margin-left:0;text-align:left}
%R% .ct-more{display:none}
%R% .ct-tr[data-open] .ct-more{display:flex}
%R% .ct-tr[data-open] .ct-title.ct-more{display:block}
%R% .ct-hide{display:none !important}
%R% .ct-td:last-child{border-bottom-width:0}
%R% .ct-toggle{display:flex;justify-content:flex-start}
%R% .ct-mobilebar{display:flex;flex-wrap:wrap;align-items:center;gap:.75rem;padding:.75rem;border-bottom:1px solid rgb(148 163 184 / .35)}
}
CSS
    );
}

// Le script (composant Alpine + registre) n'est émis qu'une fois par page.
$emitScript = empty($GLOBALS['__core_table_script']);
$GLOBALS['__core_table_script'] = true;
?>
@if ($emitScript)
<script>
    (function () {
        var ids = new WeakMap();
        var seq = 0;
        var TYPES = ['text', 'number', 'currency', 'date', 'datetime', 'boolean', 'badge', 'link', 'html'];
        var MOBILE_MODES = ['show', 'hide', 'title', 'more'];
        var SAFE_SCHEMES = ['http', 'https', 'mailto', 'tel'];
        var BADGE_BASE = 'inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset ';
        var BADGES = {
            default: 'bg-slate-100 text-slate-700 ring-slate-500/20 dark:bg-slate-700 dark:text-slate-200 dark:ring-slate-500/30',
            success: 'bg-green-50 text-green-700 ring-green-600/20 dark:bg-green-500/10 dark:text-green-400 dark:ring-green-500/30',
            warning: 'bg-amber-50 text-amber-800 ring-amber-600/20 dark:bg-amber-500/10 dark:text-amber-400 dark:ring-amber-500/30',
            danger: 'bg-red-50 text-red-700 ring-red-600/20 dark:bg-red-500/10 dark:text-red-400 dark:ring-red-500/30',
            info: 'bg-blue-50 text-blue-700 ring-blue-600/20 dark:bg-blue-500/10 dark:text-blue-400 dark:ring-blue-500/30',
            neutral: 'bg-gray-50 text-gray-600 ring-gray-500/20 dark:bg-gray-500/10 dark:text-gray-400 dark:ring-gray-500/30'
        };

        // Lecture sûre d'un chemin pointé ('data.items') : jamais d'exception.
        function readPath(obj, path) {
            if (!path) return undefined;
            var cur = obj;
            var parts = String(path).split('.');
            for (var i = 0; i < parts.length; i++) {
                if (cur === null || cur === undefined) return undefined;
                cur = cur[parts[i]];
            }
            return cur;
        }

        // Appelle store.a.b(...args) avec le bon `this`, si la méthode existe.
        function callPath(obj, path, args) {
            var parts = String(path).split('.');
            var name = parts.pop();
            var parent = parts.length ? readPath(obj, parts.join('.')) : obj;
            if (parent && typeof parent[name] === 'function') {
                return parent[name].apply(parent, args || []);
            }
        }

        function norm(s) {
            return String(s === null || s === undefined ? '' : s).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
        }

        function humanize(key) {
            var t = String(key).replace(/[_\-.]+/g, ' ').replace(/([a-z])([A-Z])/g, '$1 $2').trim();
            return t ? t.charAt(0).toUpperCase() + t.slice(1) : String(key);
        }

        function safeHref(url) {
            if (url === null || url === undefined) return null;
            var u = String(url).trim();
            if (u === '') return null;
            var probe = u.replace(/[\x00-\x20]+/g, '');
            var m = /^([a-z][a-z0-9+.\-]*):/i.exec(probe);
            if (m && SAFE_SCHEMES.indexOf(m[1].toLowerCase()) === -1) return null;
            return u;
        }

        function cssLength(v) {
            return typeof v === 'string' && /^\d+(\.\d+)?(px|rem|em|%|vw|vh|ch)$/.test(v.trim()) ? v.trim() : null;
        }
        function parseDate(v) {
            if (v instanceof Date) return v;
            var s = String(v).trim();
            // « 2026-10-21 14:30:00 » → ISO ; sans fuseau, on suppose l'heure locale du serveur = UTC.
            if (/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/.test(s)) s = s.replace(' ', 'T') + 'Z';
            return new Date(s);
        }
        // Équivalent JS de Table::normalizeColumns() pour les colonnes fournies par le store.
        function normalizeColumn(raw, i, defaultSortable) {
            if (raw === null || raw === undefined) raw = {};
            if (typeof raw !== 'object') raw = { label: String(raw) };
            var key = raw.key !== undefined && raw.key !== null && raw.key !== '' ? String(raw.key) : 'col' + i;
            var type = TYPES.indexOf(raw.type) > -1 ? raw.type : 'text';
            var numeric = type === 'number' || type === 'currency';
            var DATE_FORMATS = ['date', 'datetime', 'time', 'short', 'long', 'relative'];
            var rawFormat = raw.format !== undefined ? raw.format : raw.formated; // alias
            var format = (typeof rawFormat === 'string' && DATE_FORMATS.indexOf(rawFormat) > -1)
                ? rawFormat
                : (rawFormat && typeof rawFormat === 'object' ? rawFormat : null);
            if (format && TYPES.indexOf(raw.type) === -1) {
                // Le format impose le type pour que tri/filtre/export restent cohérents.
                type = (format === 'date' || format === 'short' || format === 'long') ? 'date' : 'datetime';
                numeric = false;
            }

            return {
                key: key,
                label: raw.label !== undefined && raw.label !== null && raw.label !== '' ? String(raw.label) : humanize(key),
                type: type,
                format: format,
                sortable: raw.sortable !== undefined ? !!raw.sortable : !!defaultSortable,
                align: ['left', 'center', 'right'].indexOf(raw.align) > -1 ? raw.align : (numeric ? 'right' : 'left'),
                width: cssLength(raw.width),
                hidden: !!raw.hidden,
                hideable: raw.hideable !== false,
                hideBelow: ['sm', 'md', 'lg', 'xl'].indexOf(raw.hideBelow) > -1 ? raw.hideBelow : null,
                mobile: MOBILE_MODES.indexOf(raw.mobile) > -1 ? raw.mobile : 'show',
                mobileLabel: raw.mobileLabel !== false,
                filterable: !!raw.filterable,
                filter: raw.filter === 'select' ? 'select' : 'text',
                options: Array.isArray(raw.options) ? raw.options.map(String) : [],
                searchable: raw.searchable !== false,
                exportable: raw.exportable !== false,
                nowrap: !!raw.nowrap,
                truncate: !!raw.truncate,
                class: String(raw.class || ''),
                headerClass: String(raw.headerClass || ''),
                cellClass: String(raw.cellClass || ''),
                url: safeHref(raw.url),
                decimals: raw.decimals !== undefined && raw.decimals !== null && !isNaN(Number(raw.decimals)) ? Math.max(0, Math.min(10, Number(raw.decimals))) : null,
                currency: typeof raw.currency === 'string' && /^[A-Za-z]{3}$/.test(raw.currency) ? raw.currency.toUpperCase() : null,
                variants: raw.variants && typeof raw.variants === 'object' ? raw.variants : {},
                labels: raw.labels && typeof raw.labels === 'object' ? raw.labels : {},
                href: typeof raw.href === 'string' ? raw.href : null
            };
        }

        function component(config) {
            var persistKey = 'core-table:' + config.id;

            // Exécution des appels délégués : hors réactivité (AbortController natif,
            // compteur, file de coalescence). Un jeu de variables par tableau.
            var controller = null;   // AbortController de la dernière requête
            var runSeq = 0;          // seule la dernière requête met à jour pending/error
            var queued = null;       // raisons en attente dans le tick courant
            var queuedDone = null;   // Promise de l'appel coalescé

            return {
                config: config,
                search: '',
                sortKey: config.sort.key,
                sortDir: config.sort.dir,
                page: 1,
                pageSize: config.pageSize,
                selected: {},
                expanded: {},           // mode cartes : lignes dont le détail (« Voir plus ») est ouvert
                density: config.density,
                hiddenCols: {},
                filters: {},
                showFilters: false,
                colMenu: false,
                localLoading: config.loading,
                remoteLoading: false,   // une Promise déléguée est en cours
                runError: null,         // erreur de la dernière requête déléguée

                init: function () {
                    var self = this;
                    var initialPageSize = this.pageSize;
                    this.restore();
                    // Chaque changement remet la page à 1 ; si la fonctionnalité est
                    // déléguée, il déclenche UN appel (coalescé par enqueue()).
                    this.$watch('search', function () { self.page = 1; self.trigger('search', 'search'); });
                    this.$watch('filters', function () { self.page = 1; self.trigger('filter', 'filter'); });
                    this.$watch('pageSize', function () { self.page = 1; self.persist(); self.trigger('page', 'pageSize'); });
                    this.$watch('density', function () { self.persist(); });
                    this.$watch('hiddenCols', function () { self.persist(); });
                    // Erreur signalée par le store (storeErrorKey) : même événement que les rejets.
                    this.$watch('error', function (e) {
                        if (e && !self.runError) self.emit('table-error', { reason: 'store', error: e });
                    });
                    var registry = Alpine.store('tables');
                    if (registry) registry.register(config.id, this);
                    if (config.store) {
                        if (config.autoload) this.enqueue('init');
                        // Taille de page restaurée (persist) : la pagination déléguée doit le savoir.
                        if (this.pageSize !== initialPageSize) this.trigger('page', 'pageSize');
                    }
                },

                destroy: function () {
                    var registry = Alpine.store('tables');
                    if (registry) registry.unregister(config.id, this);
                },

                // ---- Persistance (densité, colonnes, taille de page) ----------
                restore: function () {
                    if (!config.persist) return;
                    try {
                        var raw = window.localStorage.getItem(persistKey);
                        if (!raw) return;
                        var s = JSON.parse(raw);
                        if (s.density === 'compact' || s.density === 'comfortable') this.density = s.density;
                        if (s.hiddenCols && typeof s.hiddenCols === 'object') this.hiddenCols = s.hiddenCols;
                        if (config.pageSize > 0 && config.pageSizes.indexOf(s.pageSize) > -1) this.pageSize = s.pageSize;
                    } catch (e) { /* stockage indisponible ou corrompu : on ignore */ }
                },
                persist: function () {
                    if (!config.persist) return;
                    try {
                        window.localStorage.setItem(persistKey, JSON.stringify({
                            density: this.density,
                            hiddenCols: this.hiddenCols,
                            pageSize: this.pageSize
                        }));
                    } catch (e) { /* ignoré */ }
                },

                // ---- Source de données : store Alpine ou valeurs PHP ---------
                // Tout est calculé à chaque accès (getters) : rien n'est copié dans
                // l'état local, donc la réactivité du store est conservée.
                get dataStore() {
                    return config.store ? Alpine.store(config.store) : null;
                },
                get rows() {
                    if (config.store) {
                        var r = readPath(this.dataStore, config.storeRowsKey);
                        return Array.isArray(r) ? r : [];
                    }
                    return config.rows;
                },
                get isLoading() {
                    if (config.store) return !!readPath(this.dataStore, config.storeLoadingKey) || !!this.remoteLoading;
                    return !!this.localLoading;
                },
                // Erreur d'une Promise rejetée, ou valeur non vide au chemin storeErrorKey.
                get error() {
                    if (this.runError) return this.runError;
                    if (config.store && config.storeErrorKey) {
                        var e = readPath(this.dataStore, config.storeErrorKey);
                        if (e) return e;
                    }
                    return null;
                },
                get columns() {
                    if (config.store && config.storeColumnsKey) {
                        var c = readPath(this.dataStore, config.storeColumnsKey);
                        if (Array.isArray(c) && c.length) {
                            return c.map(function (raw, i) { return normalizeColumn(raw, i, config.sortable); });
                        }
                    }
                    return config.columns;
                },
                get visibleColumns() {
                    var self = this;
                    return this.columns.filter(function (c) { return self.isVisible(c); });
                },
                get hideableColumns() {
                    return this.columns.filter(function (c) { return c.hideable; });
                },
                get filterableColumns() {
                    return this.columns.filter(function (c) { return c.filterable; });
                },
                get sortableColumns() {
                    return this.visibleColumns.filter(function (c) { return c.sortable; });
                },
                get colCount() {
                    return this.visibleColumns.length + (config.selectable ? 1 : 0);
                },
                isVisible: function (col) {
                    var h = this.hiddenCols[col.key];
                    return h === undefined ? !col.hidden : !h;
                },
                toggleColumn: function (col) {
                    this.hiddenCols[col.key] = this.isVisible(col);
                },
                toggleDensity: function () {
                    this.density = this.density === 'compact' ? 'comfortable' : 'compact';
                },
                reload: function () {
                    if (!config.store) return;
                    if (config.remote && config.remote.query) return this.enqueue('reload');
                    if (config.storeReloadMethod) {
                        return callPath(this.dataStore, config.storeReloadMethod);
                    }
                },

                // ---- Mode cartes (responsive = stack) -------------------------
                get isStack() {
                    return config.responsive === 'stack';
                },
                // Au moins une colonne visible est repliée derrière « Voir plus ».
                get hasMore() {
                    return this.visibleColumns.some(function (c) { return c.mobile === 'more'; });
                },
                isExpanded: function (row) {
                    return !!this.expanded[this.rowId(row)];
                },
                toggleExpanded: function (row) {
                    var id = this.rowId(row);
                    if (this.expanded[id]) { delete this.expanded[id]; } else { this.expanded[id] = true; }
                },

                // ---- Délégation au store --------------------------------------
                // Qui fait quoi : 'search' | 'sort' | 'filter' | 'page'.
                isRemote: function (feature) {
                    if (!config.store) return false;
                    var r = config.remote || {};
                    return !!(r[feature] || r.query);
                },
                get anyRemote() {
                    return this.isRemote('search') || this.isRemote('sort') || this.isRemote('filter') || this.isRemote('page');
                },
                trigger: function (feature, reason) {
                    if (this.isRemote(feature)) this.enqueue(reason);
                },
                // Coalesce tous les déclenchements du même tick en UN seul run().
                enqueue: function (reason) {
                    var self = this;
                    if (queued === null) {
                        queued = [];
                        queuedDone = Promise.resolve().then(function () {
                            var reasons = queued;
                            queued = null;
                            return self.run(reasons);
                        });
                    }
                    if (queued.indexOf(reason) === -1) queued.push(reason);
                    return queuedDone;
                },
                // Contexte figé transmis au store (voir le docblock de Table.php).
                buildCtx: function (reason, signal) {
                    var self = this;
                    var filters = {};
                    Object.keys(this.filters).forEach(function (k) {
                        var v = self.filters[k];
                        if (v !== undefined && v !== null && String(v) !== '') filters[k] = String(v);
                    });
                    return Object.freeze({
                        id: config.id,
                        search: String(this.search).trim(),
                        sort: Object.freeze({ key: this.sortKey, dir: this.sortDir }),
                        filters: Object.freeze(filters),
                        page: Math.max(1, this.page),
                        pageSize: this.pageSize,
                        signal: signal,
                        reason: reason
                    });
                },
                // Choisit la ou les méthodes à appeler pour les raisons données.
                plan: function (reasons) {
                    var r = config.remote || {};
                    var first = reasons.indexOf('init') > -1 ? 'init' : reasons[0];
                    if (r.query) {
                        return [{ reason: first, path: r.query, args: function (ctx) { return [ctx]; } }];
                    }
                    var calls = [];
                    var seen = {};
                    reasons.forEach(function (reason) {
                        var feature, path, args;
                        switch (reason) {
                            case 'search':
                                feature = 'search'; path = r.search;
                                args = function (ctx) { return [ctx.search, ctx]; };
                                break;
                            case 'sort':
                                feature = 'sort'; path = r.sort;
                                args = function (ctx) { return [ctx.sort.key, ctx.sort.dir, ctx]; };
                                break;
                            case 'filter':
                                feature = 'filter'; path = r.filter;
                                args = function (ctx) { return [ctx.filters, ctx]; };
                                break;
                            case 'page':
                            case 'pageSize':
                                feature = 'page'; path = r.page;
                                args = function (ctx) { return [ctx.page, ctx.pageSize, ctx]; };
                                break;
                            default: // init : sans storeQueryMethod, on retombe sur storeReloadMethod
                                feature = 'reload'; path = config.storeReloadMethod;
                                args = function () { return []; };
                        }
                        if (path && !seen[feature]) {
                            seen[feature] = true;
                            calls.push({ reason: reason, path: path, args: args });
                        }
                    });
                    return calls;
                },
                // Appelle le store. Une nouvelle requête annule l'ancienne (abort) ;
                // seule la dernière peut modifier remoteLoading / runError.
                run: function (reasons) {
                    var self = this;
                    var store = this.dataStore;
                    var calls = store ? this.plan(reasons) : [];
                    if (!calls.length) return Promise.resolve();

                    if (controller) controller.abort();
                    controller = typeof AbortController === 'function' ? new AbortController() : null;
                    var signal = controller ? controller.signal : undefined;
                    var mine = ++runSeq;
                    var pending = [];

                    this.runError = null;
                    calls.forEach(function (c) {
                        try {
                            var res = callPath(store, c.path, c.args(self.buildCtx(c.reason, signal)));
                            if (res && typeof res.then === 'function') pending.push(res);
                        } catch (e) {
                            self.fail(e, c.reason, mine);
                        }
                    });

                    this.remoteLoading = pending.length > 0;
                    if (!pending.length) return Promise.resolve();
                    return Promise.all(pending).then(function (values) {
                        if (mine === runSeq) self.remoteLoading = false;
                        return values;
                    }, function (err) {
                        if (mine === runSeq) self.remoteLoading = false;
                        self.fail(err, calls[0].reason, mine);
                    });
                },
                fail: function (err, reason, mine) {
                    if (mine !== runSeq) return;                          // requête périmée
                    if (err && err.name === 'AbortError') return;         // annulation volontaire
                    this.runError = err || true;
                    this.emit('table-error', { reason: reason, error: err });
                },
                t: function (key, vars) {
                    var text = (config.labels && config.labels[key]) || key;
                    return text.replace(/\{(\w+)\}/g, function (m, k) {
                        return vars && vars[k] !== undefined ? vars[k] : m;
                    });
                },
                emit: function (name, detail) {
                    this.$dispatch(name, Object.assign({ id: config.id }, detail || {}));
                },

                // ---- Valeurs et affichage des cellules ------------------------
                cell: function (row, col) {
                    if (row === null || row === undefined || typeof row !== 'object') return undefined;
                    if (Object.prototype.hasOwnProperty.call(row, col.key)) return row[col.key];
                    return readPath(row, col.key);
                },
                // Ancien format : une cellule peut être un objet { text, html, url, variant, ... }.
                cellObject: function (row, col) {
                    var v = this.cell(row, col);
                    return v !== null && typeof v === 'object' ? v : null;
                },
                plain: function (row, col) {
                    var v = this.cell(row, col);
                    if (v !== null && typeof v === 'object') {
                        v = v.text !== undefined ? v.text : (v.value !== undefined ? v.value : v.label);
                    }
                    return v === undefined ? null : v;
                },
                display: function (row, col, absolute) {
                    var v = this.plain(row, col);
                    if (v === null || v === '') return '';
                    var loc = config.locale;
                    try {
                        switch (col.type) {
                            case 'number':
                            case 'currency': {
                                var n = Number(v);
                                if (isNaN(n)) return String(v);
                                var opts = {};
                                if (col.type === 'currency') {
                                    opts.style = 'currency';
                                    opts.currency = col.currency || config.currency;
                                }
                                if (col.decimals !== null && col.decimals !== undefined) {
                                    opts.minimumFractionDigits = col.decimals;
                                    opts.maximumFractionDigits = col.decimals;
                                }
                                return new Intl.NumberFormat(loc, opts).format(n);
                            }
                            case 'date':
                            case 'datetime': {
                                var d = parseDate(v);
                                if (isNaN(d.getTime())) return String(v);
                                var isDateOnly = /^\d{4}-\d{2}-\d{2}$/.test(String(v));
                                if (col.format === 'relative' && !absolute) return this.relative(d);
                                var fmt;
                                if (col.format && typeof col.format === 'object') fmt = Object.assign({}, col.format);
                                else if (col.format === 'short') fmt = { day: '2-digit', month: '2-digit', year: 'numeric' };
                                else if (col.format === 'long') fmt = { dateStyle: 'full' };
                                else if (col.format === 'time') fmt = { timeStyle: 'short' };
                                else if (col.format === 'datetime' || col.format === 'relative' || col.type === 'datetime') fmt = { dateStyle: 'medium', timeStyle: 'short' };
                                else fmt = { dateStyle: 'medium' };
                                if (isDateOnly) fmt.timeZone = 'UTC';
                                return new Intl.DateTimeFormat(loc, fmt).format(d);
                            }
                            case 'boolean':
                                return this.truthy(v) ? this.t('yes') : this.t('no');
                            case 'badge':
                                return (col.labels && col.labels[String(v)]) || String(v);
                            default:
                                return String(v);
                        }
                    } catch (e) {
                        return String(v);
                    }
                },
                truthy: function (v) {
                    return v === true || v === 1 || v === '1' || v === 'true';
                },
                relative: function (d) {
                    var diff = (d.getTime() - Date.now()) / 1000;
                    var units = [['year', 31536000], ['month', 2592000], ['week', 604800],
                    ['day', 86400], ['hour', 3600], ['minute', 60]];
                    var rtf = new Intl.RelativeTimeFormat(config.locale, { numeric: 'auto' });
                    for (var i = 0; i < units.length; i++) {
                        if (Math.abs(diff) >= units[i][1]) {
                            return rtf.format(Math.round(diff / units[i][1]), units[i][0]);
                        }
                    }
                    return rtf.format(Math.round(diff), 'second');
                },
                // Quel gabarit par défaut pour cette cellule : slot | html | badge | link | text.
                kind: function (row, col) {
                    if (config.cellSlotKeys.indexOf(col.key) > -1) return 'slot';
                    var o = this.cellObject(row, col);
                    if (col.type === 'html' || (o && typeof o.html === 'string')) return 'html';
                    if (col.type === 'badge') return 'badge';
                    if (col.type === 'link' || (o && o.url)) return 'link';
                    return 'text';
                },
                // HTML de confiance : uniquement pour les colonnes `html` explicites
                // (ou une cellule { html }). Aucune autre donnée n'passe par x-html.
                rawHtml: function (row, col) {
                    var o = this.cellObject(row, col);
                    if (o && typeof o.html === 'string') return o.html;
                    var v = this.plain(row, col);
                    return v === null ? '' : String(v);
                },
                badgeClass: function (row, col) {
                    var o = this.cellObject(row, col);
                    var v = this.plain(row, col);
                    var variant = (o && o.variant) || (col.variants && col.variants[String(v)]) || 'default';
                    return BADGE_BASE + (BADGES[variant] || BADGES.default);
                },
                linkHref: function (row, col) {
                    var o = this.cellObject(row, col);
                    if (o && o.url) return safeHref(o.url) || '#';
                    if (col.href) {
                        var self = this;
                        var url = col.href.replace(/\{([\w.]+)\}/g, function (m, k) {
                            var val = self.cell(row, { key: k });
                            return encodeURIComponent(val === null || val === undefined ? '' : val);
                        });
                        return safeHref(url) || '#';
                    }
                    return safeHref(this.plain(row, col)) || '#';
                },

                // ---- Filtrage, tri, pagination --------------------------------
                get hasActiveFilters() {
                    var self = this;
                    return this.search.trim() !== '' || Object.keys(this.filters).some(function (k) {
                        return String(self.filters[k] === undefined || self.filters[k] === null ? '' : self.filters[k]) !== '';
                    });
                },
                resetFilters: function () {
                    this.search = '';
                    this.filters = {};
                },
                get filteredRows() {
                    var self = this;
                    var remoteSearch = this.isRemote('search');
                    var remoteFilter = this.isRemote('filter');
                    // Tout délégué : les lignes du store sont exactement celles affichées.
                    if (remoteSearch && remoteFilter) return this.rows;
                    var q = remoteSearch ? '' : norm(this.search.trim());
                    var cols = this.columns;
                    var searchCols = cols.filter(function (c) { return c.searchable; });
                    var active = remoteFilter ? [] : cols.filter(function (c) {
                        var f = self.filters[c.key];
                        return c.filterable && f !== undefined && f !== null && String(f) !== '';
                    });
                    return this.rows.filter(function (row) {
                        for (var i = 0; i < active.length; i++) {
                            var c = active[i];
                            var f = norm(self.filters[c.key]);
                            if (c.filter === 'select') {
                                if (norm(self.plain(row, c)) !== f) return false;
                            } else if (norm(self.display(row, c, true)).indexOf(f) === -1) {
                                return false;
                            }
                        }
                        if (q === '') return true;
                        return searchCols.some(function (c) { return norm(self.display(row, c, true)).indexOf(q) !== -1; });
                    });
                },
                sortValue: function (row, col) {
                    var v = this.plain(row, col);
                    if (v === null || v === '') return null;
                    if (col.type === 'number' || col.type === 'currency') {
                        var n = Number(v);
                        return isNaN(n) ? null : n;
                    }
                    if (col.type === 'date' || col.type === 'datetime') {
                        var t = parseDate(v).getTime();
                        return isNaN(t) ? null : t;
                    }
                    if (col.type === 'boolean') return this.truthy(v) ? 1 : 0;
                    return String(v);
                },
                get sortedRows() {
                    var list = this.filteredRows;
                    var key = this.sortKey;
                    if (!key || this.isRemote('sort')) return list;
                    var col = this.columns.find(function (c) { return c.key === key; });
                    if (!col) return list;
                    var self = this;
                    var dir = this.sortDir === 'desc' ? -1 : 1;
                    var collator = new Intl.Collator(config.locale, { numeric: true, sensitivity: 'base' });
                    return list.slice().sort(function (a, b) {
                        var va = self.sortValue(a, col);
                        var vb = self.sortValue(b, col);
                        if (va === null && vb === null) return 0;
                        if (va === null) return 1;   // valeurs vides toujours en bas
                        if (vb === null) return -1;
                        if (typeof va === 'number' && typeof vb === 'number') return (va - vb) * dir;
                        return collator.compare(String(va), String(vb)) * dir;
                    });
                },
                sortBy: function (col) {
                    if (!col.sortable) return;
                    if (this.sortKey === col.key) {
                        if (this.sortDir === 'asc') {
                            this.sortDir = 'desc';
                        } else {
                            this.sortKey = null;
                            this.sortDir = 'asc';
                        }
                    } else {
                        this.sortKey = col.key;
                        this.sortDir = 'asc';
                    }
                    this.page = 1;
                    this.emit('table-sort', { key: this.sortKey, dir: this.sortDir });
                    this.trigger('sort', 'sort');
                },
                // Tri depuis la barre mobile (liste déroulante) : colonne choisie, sens conservé.
                setSort: function (key) {
                    key = key ? String(key) : null;
                    if (key !== null && !this.sortableColumns.some(function (c) { return c.key === key; })) return;
                    this.sortKey = key;
                    if (key === null) this.sortDir = 'asc';
                    this.page = 1;
                    this.emit('table-sort', { key: this.sortKey, dir: this.sortDir });
                    this.trigger('sort', 'sort');
                },
                toggleSortDir: function () {
                    if (!this.sortKey) return;
                    this.sortDir = this.sortDir === 'asc' ? 'desc' : 'asc';
                    this.page = 1;
                    this.emit('table-sort', { key: this.sortKey, dir: this.sortDir });
                    this.trigger('sort', 'sort');
                },
                ariaSort: function (col) {
                    if (!col.sortable) return null;
                    if (this.sortKey !== col.key) return 'none';
                    return this.sortDir === 'desc' ? 'descending' : 'ascending';
                },
                // Total fourni par le store (storeTotalKey), ou null s'il est inconnu.
                get remoteTotal() {
                    if (!config.store || !config.storeTotalKey) return null;
                    var v = readPath(this.dataStore, config.storeTotalKey);
                    if (v === undefined || v === null || v === '') return null;
                    var n = Number(v);
                    return isFinite(n) && n >= 0 ? Math.floor(n) : null;
                },
                get total() {
                    if (this.isRemote('page')) {
                        var t = this.remoteTotal;
                        return t === null ? this.rows.length : t;   // repli : lignes chargées
                    }
                    return this.sortedRows.length;
                },
                get lastPage() {
                    return this.pageSize > 0 ? Math.max(1, Math.ceil(this.total / this.pageSize)) : 1;
                },
                get currentPage() {
                    var p = Math.max(1, this.page);
                    // Total inconnu : on ne rabote pas la page demandée.
                    if (this.isRemote('page') && this.remoteTotal === null) return p;
                    return Math.min(p, this.lastPage);
                },
                get pageRows() {
                    var all = this.sortedRows;
                    // Pagination déléguée : les lignes du store SONT la page.
                    if (!this.pageSize || this.isRemote('page')) return all;
                    var start = (this.currentPage - 1) * this.pageSize;
                    return all.slice(start, start + this.pageSize);
                },
                get pageButtons() {
                    var last = this.lastPage;
                    if (last <= 1) return [];
                    var max = 5;
                    var start = Math.max(1, Math.min(this.currentPage - 2, last - max + 1));
                    var end = Math.min(last, start + max - 1);
                    var out = [];
                    for (var p = start; p <= end; p++) out.push(p);
                    return out;
                },
                get summary() {
                    if (this.total === 0) return this.t('summaryEmpty');
                    var from = (this.currentPage - 1) * this.pageSize + 1;
                    var to = Math.min(this.currentPage * this.pageSize, this.total);
                    if (this.isRemote('page')) {
                        to = from + this.pageRows.length - 1;
                        if (this.remoteTotal !== null) to = Math.min(to, this.total);
                        to = Math.max(from, to);
                    }
                    return this.t('summary', { from: from, to: to, total: this.total });
                },
                goTo: function (n) {
                    var previous = this.page;
                    var unbounded = this.isRemote('page') && this.remoteTotal === null;
                    this.page = unbounded ? Math.max(1, n) : Math.min(Math.max(1, n), this.lastPage);
                    this.emit('table-page', { page: this.page, pageSize: this.pageSize });
                    if (this.page !== previous) this.trigger('page', 'page');
                },
                // « Aucun résultat » (filtres/recherche) plutôt que « aucune donnée ».
                // Local : des lignes existent mais aucune ne passe. Délégué : le store
                // renvoie aussi rows = [] pour une recherche vide, d'où hasActiveFilters.
                get isNoResults() {
                    if (this.rows.length > 0) return true;
                    return this.anyRemote && this.hasActiveFilters;
                },

                // ---- Sélection ------------------------------------------------
                // Clé de ligne : rowKey ; à défaut, un identifiant stable par objet.
                rowId: function (row) {
                    if (row === null || typeof row !== 'object') return String(row);
                    var v = row[config.rowKey];
                    if (v !== undefined && v !== null && v !== '') return String(v);
                    var raw = Alpine.raw(row);
                    var id = ids.get(raw);
                    if (id === undefined) {
                        id = '~' + (++seq);
                        ids.set(raw, id);
                    }
                    return id;
                },
                isSelected: function (row) {
                    return !!this.selected[this.rowId(row)];
                },
                get selectedRows() {
                    var self = this;
                    return this.rows.filter(function (r) { return self.isSelected(r); });
                },
                get selectedCount() {
                    return this.selectedRows.length;
                },
                get allPageSelected() {
                    var self = this;
                    var page = this.pageRows;
                    return page.length > 0 && page.every(function (r) { return self.isSelected(r); });
                },
                get somePageSelected() {
                    var self = this;
                    return !this.allPageSelected && this.pageRows.some(function (r) { return self.isSelected(r); });
                },
                emitSelection: function () {
                    this.emit('table-selection', { count: this.selectedCount, ids: Object.keys(this.selected) });
                },
                toggleRow: function (row) {
                    var id = this.rowId(row);
                    if (this.selected[id]) { delete this.selected[id]; } else { this.selected[id] = true; }
                    this.emitSelection();
                },
                togglePage: function () {
                    var self = this;
                    var all = this.allPageSelected;
                    this.pageRows.forEach(function (r) {
                        var id = self.rowId(r);
                        if (all) { delete self.selected[id]; } else { self.selected[id] = true; }
                    });
                    this.emitSelection();
                },
                selectAllResults: function () {
                    // Pagination déléguée : on ne connaît que les lignes chargées.
                    if (this.isRemote('page')) return;
                    var self = this;
                    this.sortedRows.forEach(function (r) { self.selected[self.rowId(r)] = true; });
                    this.emitSelection();
                },
                clearSelection: function () {
                    this.selected = {};
                    this.emitSelection();
                },
                rowClick: function (row, index, event) {
                    if (event && event.target && event.target.closest && event.target.closest('a,button,input,select,textarea,label')) return;
                    this.emit('table-row-click', { row: Alpine.raw(row), index: index, key: this.rowId(row) });
                },

                // ---- Classes (écrites en toutes lettres pour Tailwind) --------
                get cellPad() {
                    return this.density === 'compact' ? 'px-3 py-1.5' : 'px-4 py-3';
                },
                hideClass: function (col) {
                    switch (col.hideBelow) {
                        case 'sm': return 'hidden sm:table-cell';
                        case 'md': return 'hidden md:table-cell';
                        case 'lg': return 'hidden lg:table-cell';
                        case 'xl': return 'hidden xl:table-cell';
                        default: return '';
                    }
                },
                alignClass: function (col) {
                    return col.align === 'right' ? 'text-right' : (col.align === 'center' ? 'text-center' : 'text-left');
                },
                justifyClass: function (col) {
                    return col.align === 'right' ? 'justify-end' : (col.align === 'center' ? 'justify-center' : 'justify-start');
                },
                headClass: function (col) {
                    return [this.cellPad, this.alignClass(col), this.hideClass(col), 'whitespace-nowrap', col.headerClass].filter(Boolean).join(' ');
                },
                // Mode cartes : classes `ct-*` pilotées par le CSS scopé émis par la vue.
                mobileClass: function (col) {
                    if (config.responsive !== 'stack') return '';
                    return [
                        col.mobile === 'title' ? 'ct-title' : '',
                        col.mobile === 'more' ? 'ct-more' : '',
                        col.mobile === 'hide' ? 'ct-hide' : '',
                        col.mobileLabel ? '' : 'ct-nolabel'
                    ].filter(Boolean).join(' ');
                },
                cellClass: function (col) {
                    return [this.cellPad, this.alignClass(col), this.hideClass(col),
                    col.nowrap ? 'whitespace-nowrap' : '',
                    col.truncate ? 'max-w-xs truncate' : '',
                    this.mobileClass(col),
                    col.class, col.cellClass].filter(Boolean).join(' ');
                },
                widthStyle: function (col) {
                    return col.width ? 'width:' + col.width : '';
                },
                rowClass: function (row, index, striped, hover) {
                    var c = [];
                    if (this.isSelected(row)) {
                        c.push('bg-indigo-50 dark:bg-indigo-500/10');
                    } else if (striped && index % 2 === 1) {
                        c.push('bg-slate-50/60 dark:bg-slate-800/40');
                    }
                    if (hover) c.push('hover:bg-slate-100/70 dark:hover:bg-slate-800');
                    if (config.rowClickable) c.push('cursor-pointer');
                    if (row && typeof row._class === 'string') c.push(row._class);
                    return c.join(' ');
                },

                // ---- Export CSV -----------------------------------------------
                exportCsv: function () {
                    var self = this;
                    var sep = config.csvSeparator;
                    var cols = this.visibleColumns.filter(function (c) { return c.exportable; });
                    var src = this.selectedCount > 0
                        ? this.sortedRows.filter(function (r) { return self.isSelected(r); })
                        : this.sortedRows;
                    var esc = function (value, col) {
                        var s = value === null || value === undefined ? '' : String(value);
                        if (col && col.type === 'html') s = s.replace(/<[^>]*>/g, '');
                        // Neutralise l'injection de formules (Excel/Calc) sur les cellules texte.
                        if (!(col && (col.type === 'number' || col.type === 'currency')) && /^[=+\-\x40\t\r]/.test(s)) s = "'" + s;
                        if (s.indexOf(sep) > -1 || /["\r\n]/.test(s)) s = '"' + s.replace(/"/g, '""') + '"';
                        return s;
                    };
                    var lines = [cols.map(function (c) { return esc(c.label); }).join(sep)];
                    src.forEach(function (row) {
                        lines.push(cols.map(function (c) {
                            return esc(c.type === 'html' ? self.rawHtml(row, c) : (c.type === 'date' || c.type === 'datetime') ? String(self.plain(row, c) || '') : self.display(row, c, true), c);
                        }).join(sep));
                    });
                    var blob = new Blob(['\uFEFF' + lines.join('\r\n')], { type: 'text/csv;charset=utf-8' });
                    var url = URL.createObjectURL(blob);
                    var a = document.createElement('a');
                    a.href = url;
                    a.download = config.exportName + '.csv';
                    document.body.appendChild(a);
                    a.click();
                    document.body.removeChild(a);
                    setTimeout(function () { URL.revokeObjectURL(url); }, 1000);
                }
            };
        }

        function boot() {
            if (!Alpine.store('tables')) {
                Alpine.store('tables', {
                    items: {},
                    register: function (id, table) { this.items[id] = table; },
                    unregister: function (id, table) { if (this.items[id] === table) delete this.items[id]; },
                    get: function (id) { return this.items[id]; }
                });
            }
            Alpine.data('coreTable', component);
        }

        if (window.Alpine) {
            boot();
        } else {
            document.addEventListener('alpine:init', boot);
        }
    })();
</script>
@endif

<div id="{{ $id }}" x-data="coreTable({!! $configAttr !!})" class="{{ $rootClass }}" role="region"
    aria-label="{{ $labels['region'] }}" :aria-busy="isLoading ? 'true' : 'false'" {!! $rootAttributes !!}>
    @if ($stack)
    <style>{!! $stackCss !!}</style>
    @endif
    <div class="{{ $shellClass }}">

        <?php /* ============================ Barre d'outils ============================ */ ?>
        @if ($hasToolbar)
        <div class="{{ $toolbarClass }}">
            <div class="flex w-full flex-wrap items-center gap-2 sm:w-auto">
                @if ($searchable)
                <div class="relative w-full sm:w-auto">
                    <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"
                        xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path fill-rule="evenodd"
                            d="M8 4a4 4 0 100 8 4 4 0 000-8zM2 8a6 6 0 1110.89 3.476l4.817 4.817a1 1 0 01-1.414 1.414l-4.816-4.816A6 6 0 012 8z"
                            clip-rule="evenodd" />
                    </svg>
                    <input type="search" x-model.debounce.{{ $searchDebounceMs }}ms="search"
                        placeholder="{{ $labels['searchPlaceholder'] }}" aria-label="{{ $labels['search'] }}"
                        class="{{ $field }} w-full pl-9 sm:w-56">
                </div>
                @endif

                @if ($hasFilterable)
                <button type="button" class="{{ $btn }}" @click="showFilters = !showFilters"
                    :aria-expanded="showFilters ? 'true' : 'false'">
                    {{ $labels['filters'] }}
                </button>
                @endif

                @if (isset($slotsHtml['toolbar']))
                {!! $slotsHtml['toolbar'] !!}
                @endif
            </div>

            <div class="{{ $actionsClass }}">
                @if ($columnToggle)
                <div class="relative" @keydown.escape="colMenu = false" @click.outside="colMenu = false">
                    <button type="button" class="{{ $btn }}" @click="colMenu = !colMenu"
                        :aria-expanded="colMenu ? 'true' : 'false'" aria-haspopup="true">
                        {{ $labels['columns'] }}
                    </button>
                    <div x-show="colMenu" x-cloak
                        class="absolute right-0 z-20 mt-2 max-h-72 w-56 max-w-[calc(100vw-2rem)] overflow-auto rounded-md border border-slate-200 bg-white p-2 shadow-lg dark:border-slate-600 dark:bg-slate-800">
                        <template x-for="col in hideableColumns" :key="col.key">
                            <label
                                class="flex cursor-pointer items-center gap-2 rounded px-2 py-1.5 text-sm text-slate-700 hover:bg-slate-50 dark:text-slate-200 dark:hover:bg-slate-700">
                                <input type="checkbox" class="{{ $checkbox }}" :checked="isVisible(col)"
                                    @change="toggleColumn(col)">
                                <span x-text="col.label"></span>
                            </label>
                        </template>
                    </div>
                </div>
                @endif

                @if ($densityToggle)
                <button type="button" class="{{ $btn }}" @click="toggleDensity()"
                    :aria-label="density === 'compact' ? t('densityComfortable') : t('densityCompact')"
                    :title="density === 'compact' ? t('densityComfortable') : t('densityCompact')">
                    <svg class="h-4 w-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor"
                        aria-hidden="true">
                        <path fill-rule="evenodd"
                            d="M2 4.75A.75.75 0 012.75 4h14.5a.75.75 0 010 1.5H2.75A.75.75 0 012 4.75zM2 10a.75.75 0 01.75-.75h14.5a.75.75 0 010 1.5H2.75A.75.75 0 012 10zm0 5.25a.75.75 0 01.75-.75h14.5a.75.75 0 010 1.5H2.75a.75.75 0 01-.75-.75z"
                            clip-rule="evenodd" />
                    </svg>
                </button>
                @endif

                @if ($exportable)
                <button type="button" class="{{ $btn }}" @click="exportCsv()" aria-label="{{ $labels['export'] }}"
                    title="{{ $labels['export'] }}">
                    <svg class="h-4 w-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor"
                        aria-hidden="true">
                        <path
                            d="M10.75 2.75a.75.75 0 00-1.5 0v8.614L6.295 8.235a.75.75 0 10-1.09 1.03l4.25 4.5a.75.75 0 001.09 0l4.25-4.5a.75.75 0 00-1.09-1.03l-2.955 3.129V2.75z" />
                        <path
                            d="M3.5 12.75a.75.75 0 00-1.5 0v2.5A2.75 2.75 0 004.75 18h10.5A2.75 2.75 0 0018 15.25v-2.5a.75.75 0 00-1.5 0v2.5c0 .69-.56 1.25-1.25 1.25H4.75c-.69 0-1.25-.56-1.25-1.25v-2.5z" />
                    </svg>
                    CSV
                </button>
                @endif

                @if (isset($slotsHtml['actions']))
                {!! $slotsHtml['actions'] !!}
                @endif
            </div>
        </div>
        @endif

        <?php /* ============================ Filtres par colonne ======================= */ ?>
        @if ($hasFilterable)
        <div x-show="showFilters" x-cloak
            class="grid gap-3 border-b border-slate-200 p-3 sm:grid-cols-2 lg:grid-cols-4 dark:border-slate-700">
            <template x-for="col in filterableColumns" :key="col.key">
                <label class="flex flex-col gap-1 text-xs font-medium text-slate-600 dark:text-slate-300">
                    <span x-text="col.label"></span>
                    <template x-if="col.filter === 'select'">
                        <select x-model="filters[col.key]" class="{{ $field }}">
                            <option value="" x-text="t('filterAll')"></option>
                            <template x-for="o in col.options" :key="o">
                                <option :value="o" x-text="o"></option>
                            </template>
                        </select>
                    </template>
                    <template x-if="col.filter !== 'select'">
                        <input type="text" x-model.debounce.{{ $filterDebounceMs }}ms="filters[col.key]"
                            :placeholder="t('filterPlaceholder')" class="{{ $field }}">
                    </template>
                </label>
            </template>
            <div class="flex items-end">
                <button type="button" class="{{ $btn }}" @click="resetFilters()" x-text="t('reset')"></button>
            </div>
        </div>
        @endif

        <?php /* ============ Barre mobile (mode cartes) : sélection de page + tri ======= */ ?>
        @if ($stack && ($selectable || $sortableAny || !empty($config['store'])))
        <div class="ct-mobilebar text-sm text-slate-600 dark:text-slate-300">
            @if ($selectable)
            <label class="inline-flex cursor-pointer items-center gap-2">
                <input type="checkbox" class="{{ $checkbox }}" :checked="allPageSelected"
                    x-effect="$el.indeterminate = somePageSelected" @change="togglePage()"
                    aria-label="{{ $labels['selectPage'] }}">
                <span>{{ $labels['selectAllShort'] ?? 'Tout sélectionner' }}</span>
            </label>
            @endif
            <template x-if="sortableColumns.length > 0">
                <div class="ml-auto flex items-center gap-2">
                    <select class="{{ $field }}" @change="setSort($event.target.value)"
                        :aria-label="t('sortPlaceholder')">
                        <option value="" :selected="!sortKey" x-text="t('sortPlaceholder')"></option>
                        <template x-for="c in sortableColumns" :key="c.key">
                            <option :value="c.key" :selected="c.key === sortKey" x-text="c.label"></option>
                        </template>
                    </select>
                    <button type="button" class="{{ $btn }}" x-show="sortKey" @click="toggleSortDir()"
                        :aria-label="sortDir === 'asc' ? t('sortAsc') : t('sortDesc')"
                        :title="sortDir === 'asc' ? t('sortAsc') : t('sortDesc')"
                        x-text="sortDir === 'asc' ? '↑' : '↓'"></button>
                </div>
            </template>
        </div>
        @endif

        <?php /* ============================ Barre de sélection ======================== */ ?>
        @if ($selectable)
        <div x-show="selectedCount > 0" x-cloak class="{{ $bulkClass }}" role="status">
            <span class="font-medium" x-text="t('selectedCount', { n: selectedCount })"></span>
            <button type="button" class="underline hover:no-underline"
                x-show="selectedCount < total && !isRemote('page')" @click="selectAllResults()"
                x-text="t('selectAllResults', { total: total })"></button>
            <button type="button" class="underline hover:no-underline" @click="clearSelection()"
                x-text="t('clearSelection')"></button>
            @if (isset($slotsHtml['bulk']))
            <div class="ml-auto flex flex-wrap items-center gap-2">
                {!! $slotsHtml['bulk'] !!}
            </div>
            @endif
        </div>
        @endif

        <?php /* ============================ Tableau =================================== */ ?>
        <div class="{{ $scrollClass }}" @if ($scrollStyle !=='' ) style="{{ $scrollStyle }}" @endif>
            <table class="{{ $tableClass }}" :class="isLoading && rows.length > 0 ? 'opacity-60' : ''">
                @if (isset($slotsHtml['caption']))
                <caption class="{{ $captionClass }}">{!! $slotsHtml['caption'] !!}</caption>
                @else
                @if ($caption)
                <caption class="{{ $captionClass }}">{{ $caption }}</caption>
                @endif
                @endif

                @if (isset($slotsHtml['colgroup']))
                <colgroup>{!! $slotsHtml['colgroup'] !!}</colgroup>
                @endif

                @if (isset($slotsHtml['thead']))
                <thead class="{{ $theadClass }}">{!! $slotsHtml['thead'] !!}</thead>
                @else
                <thead class="{{ $theadClass }}">
                    @if (isset($slotsHtml['thead-before']))
                    {!! $slotsHtml['thead-before'] !!}
                    @endif
                    <tr>
                        @if ($selectable)
                        <th scope="col" class="{{ $thClass }} w-10 px-4 py-3">
                            <input type="checkbox" class="{{ $checkbox }}" :checked="allPageSelected"
                                x-effect="$el.indeterminate = somePageSelected" @change="togglePage()"
                                aria-label="{{ $labels['selectPage'] }}">
                        </th>
                        @endif
                        <template x-for="col in visibleColumns" :key="col.key">
                            <th scope="col" class="{{ $thClass }}" :class="headClass(col)" :style="widthStyle(col)"
                                :aria-sort="ariaSort(col)">
                                <template x-if="col.url">
                                    <a :href="col.url" class="hover:text-slate-900 dark:hover:text-white"
                                        x-text="col.label"></a>
                                </template>
                                <template x-if="!col.url && col.sortable">
                                    <button type="button"
                                        class="inline-flex w-full items-center gap-1 uppercase tracking-wide hover:text-slate-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 dark:hover:text-white"
                                        :class="justifyClass(col)" @click="sortBy(col)"
                                        :aria-label="t('sortBy', { label: col.label })">
                                        <span x-text="col.label"></span>
                                        <span aria-hidden="true" class="text-xs opacity-60"
                                            x-text="sortKey === col.key ? (sortDir === 'asc' ? '↑' : '↓') : '↕'"></span>
                                    </button>
                                </template>
                                <template x-if="!col.url && !col.sortable">
                                    <span x-text="col.label"></span>
                                </template>
                            </th>
                        </template>
                    </tr>
                    @if (isset($slotsHtml['thead-after']))
                    {!! $slotsHtml['thead-after'] !!}
                    @endif
                </thead>
                @endif

                <tbody>
                    @if (isset($slotsHtml['tbody']))
                    {!! $slotsHtml['tbody'] !!}
                    @else
                    <?php /* Chargement (aucune ligne encore disponible) */ ?>
                    <template x-if="isLoading && rows.length === 0">
                        <tr>
                            <td :colspan="colCount" class="px-4 py-6">
                                @if (isset($slotsHtml['loading']))
                                {!! $slotsHtml['loading'] !!}
                                @else
                                <div class="animate-pulse space-y-3" aria-hidden="true">
                                    <div class="h-4 w-full rounded bg-slate-200 dark:bg-slate-700"></div>
                                    <div class="h-4 w-11/12 rounded bg-slate-200 dark:bg-slate-700"></div>
                                    <div class="h-4 w-10/12 rounded bg-slate-200 dark:bg-slate-700"></div>
                                    <div class="h-4 w-9/12 rounded bg-slate-200 dark:bg-slate-700"></div>
                                </div>
                                @endif
                            </td>
                        </tr>
                    </template>

                    <?php /* Erreur de chargement (remplace l'état vide) */ ?>
                    <template x-if="!isLoading && error && pageRows.length === 0">
                        <tr>
                            <td :colspan="colCount" class="px-4 py-10 text-center text-slate-500 dark:text-slate-400">
                                <div role="alert">
                                    @if (isset($slotsHtml['error']))
                                    {!! $slotsHtml['error'] !!}
                                    @else
                                    <div class="space-y-2">
                                        <p x-text="t('error')"></p>
                                        <button type="button"
                                            class="text-sm font-medium text-indigo-600 hover:underline dark:text-indigo-400"
                                            @click="reload()" x-text="t('retry')"></button>
                                    </div>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    </template>

                    <?php /* État vide / aucun résultat */ ?>
                    <template x-if="!isLoading && !error && pageRows.length === 0">
                        <tr>
                            <td :colspan="colCount" class="px-4 py-10 text-center text-slate-500 dark:text-slate-400">
                                <template x-if="!isNoResults">
                                    <div>
                                        @if (isset($slotsHtml['empty']))
                                        {!! $slotsHtml['empty'] !!}
                                        @else
                                        {{ $labels['empty'] }}
                                        @endif
                                    </div>
                                </template>
                                <template x-if="isNoResults">
                                    <div class="space-y-2">
                                        <p x-text="t('noResults')"></p>
                                        <button type="button"
                                            class="text-sm font-medium text-indigo-600 hover:underline dark:text-indigo-400"
                                            @click="resetFilters()" x-text="t('reset')"></button>
                                    </div>
                                </template>
                            </td>
                        </tr>
                    </template>

                    <?php /* Lignes */ ?>
                    <template x-for="(row, index) in pageRows" :key="rowId(row)">
                        <tr class="{{ $trClass }}"
                            :class="rowClass(row, index, {{ $striped ? 'true' : 'false' }}, {{ $hover ? 'true' : 'false' }})"
                            @if ($stack) :data-open="isExpanded(row) ? 'true' : null" @endif
                            @if ($rowClickable) tabindex="0" @click="rowClick(row, index, $event)"
                            @keydown.enter="rowClick(row, index, $event)" @endif>
                            @if ($selectable)
                            <td class="{{ $tdClass }} w-10 px-4 py-3">
                                <input type="checkbox" class="{{ $checkbox }}" :checked="isSelected(row)"
                                    @change="toggleRow(row)" aria-label="{{ $labels['selectRow'] }}">
                            </td>
                            @endif

                            @if (isset($slotsHtml['row']))
                            {!! $slotsHtml['row'] !!}
                            @else
                            <template x-for="col in visibleColumns" :key="col.key">
                                <td class="{{ $tdClass }}" :class="cellClass(col)">
                                    @if ($stack)
                                    <span class="ct-label" x-text="col.label"></span>
                                    <div class="ct-value">
                                    @endif
                                    @foreach ($cellSlotDefs as $def)
                                    <template x-if="{!! $def['cond'] !!}">{!! $def['html'] !!}</template>
                                    @endforeach
                                    <template x-if="kind(row, col) === 'html'">
                                        <span x-html="rawHtml(row, col)"></span>
                                    </template>
                                    <template x-if="kind(row, col) === 'badge'">
                                        <span :class="badgeClass(row, col)" x-text="display(row, col)"></span>
                                    </template>
                                    <template x-if="kind(row, col) === 'link'">
                                        <a :href="linkHref(row, col)"
                                            class="font-medium text-indigo-600 hover:underline dark:text-indigo-400"
                                            x-text="display(row, col)"></a>
                                    </template>
                                    <template x-if="kind(row, col) === 'text'">
                                        <span x-text="display(row, col)"></span>
                                    </template>
                                    @if ($stack)
                                    </div>
                                    @endif
                                </td>
                            </template>
                            @endif

                            @if ($stack)
                            <td class="ct-toggle {{ $tdClass }}" :class="cellPad" x-show="hasMore">
                                <button type="button"
                                    class="text-sm font-medium text-indigo-600 hover:underline dark:text-indigo-400"
                                    @click="toggleExpanded(row)" :aria-expanded="isExpanded(row) ? 'true' : 'false'"
                                    x-text="isExpanded(row) ? t('showLess') : t('showMore')"></button>
                            </td>
                            @endif
                        </tr>
                    </template>
                    @endif
                </tbody>

                @if (isset($slotsHtml['tfoot']))
                <tfoot class="{{ $tfootClass }}">{!! $slotsHtml['tfoot'] !!}</tfoot>
                @endif
            </table>
        </div>

        <?php /* ============================ Pied de carte ============================= */ ?>
        @if ($showFooter)
        <div class="{{ $footerClass }}">
            <div class="flex flex-wrap items-center gap-3">
                @if ($paginated)
                <p x-text="summary"></p>
                <template x-if="config.pageSizes.length > 1">
                    <label class="flex items-center gap-2">
                        <span>{{ $labels['perPage'] }}</span>
                        <select x-model.number="pageSize" class="{{ $field }} h-8 py-0">
                            <template x-for="n in config.pageSizes" :key="n">
                                <option :value="n" :selected="n === pageSize" x-text="n"></option>
                            </template>
                        </select>
                    </label>
                </template>
                @endif
                @if (isset($slotsHtml['footer']))
                {!! $slotsHtml['footer'] !!}
                @endif
            </div>

            @if (isset($slotsHtml['pagination']))
            <div>{!! $slotsHtml['pagination'] !!}</div>
            @else
            @if ($paginated)
            <nav aria-label="{{ $labels['pagination'] }}"
                class="flex w-full flex-wrap items-center justify-center gap-1 sm:w-auto sm:justify-end"
                x-show="lastPage > 1" x-cloak>
                <button type="button" class="{{ $pageBtn }}" :disabled="currentPage === 1"
                    @click="goTo(currentPage - 1)" aria-label="{{ $labels['prev'] }}">
                    <svg class="h-4 w-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor"
                        aria-hidden="true">
                        <path fill-rule="evenodd"
                            d="M12.707 4.293a1 1 0 010 1.414L8.414 10l4.293 4.293a1 1 0 01-1.414 1.414l-5-5a1 1 0 010-1.414l5-5a1 1 0 011.414 0z"
                            clip-rule="evenodd" />
                    </svg>
                </button>
                <?php /* Petit écran : « 2 / 9 » ; à partir de sm : boutons numérotés. */ ?>
                <span class="px-2 text-sm tabular-nums sm:hidden"
                    x-text="t('pageOf', { page: currentPage, last: lastPage })"></span>
                <div class="hidden items-center gap-1 sm:flex">
                    <template x-for="p in pageButtons" :key="p">
                        <button type="button" class="{{ $pageBtn }}"
                            :class="p === currentPage ? 'bg-indigo-600 text-white shadow-sm hover:bg-indigo-600 dark:bg-indigo-500 dark:text-white dark:hover:bg-indigo-500' : ''"
                            :aria-current="p === currentPage ? 'page' : null" :aria-label="t('page', { page: p })"
                            @click="goTo(p)" x-text="p"></button>
                    </template>
                </div>
                <button type="button" class="{{ $pageBtn }}" :disabled="currentPage === lastPage"
                    @click="goTo(currentPage + 1)" aria-label="{{ $labels['next'] }}">
                    <svg class="h-4 w-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor"
                        aria-hidden="true">
                        <path fill-rule="evenodd"
                            d="M7.293 4.293a1 1 0 011.414 0l5 5a1 1 0 010 1.414l-5 5a1 1 0 01-1.414-1.414L11.586 10 7.293 5.707a1 1 0 010-1.414z"
                            clip-rule="evenodd" />
                    </svg>
                </button>
            </nav>
            @endif
            @endif
        </div>
        @endif
    </div>

    <?php /* Annonce du chargement pour les lecteurs d'écran */ ?>
    <div class="sr-only" aria-live="polite" x-text="isLoading ? t('loading') : ''"></div>
</div>