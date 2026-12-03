<?php

declare(strict_types=1);

namespace Core\View\Component;

/**
 * Composant tableau : tri, recherche, filtres par colonne, pagination,
 * sélection de lignes, colonnes masquables, densité, export CSV, état de
 * chargement, mode sombre. Le comportement tourne côté client dans Alpine.js
 * (voir table.view.php) ; ce composant PHP normalise colonnes et lignes et
 * prépare la configuration.
 *
 * ── Deux sources de données ──────────────────────────────────────────────
 *
 * 1) Valeurs PHP directes (les lignes sont embarquées dans la page) :
 *
 *   <x-table id="orders" :columns="$columns" :rows="$rows" searchable sortable
 *            :page-size="10" selectable column-toggle exportable />
 *
 * 2) Store Alpine (les lignes vivent côté navigateur, réactives : fetch,
 *    polling, WebSocket... il suffit de modifier `Alpine.store('orders').rows`) :
 *
 *   <x-table id="orders" store="orders" :columns="$columns" searchable :page-size="10" />
 *
 *   document.addEventListener('alpine:init', () => {
 *       Alpine.store('orders', { rows: [], loading: true, async load() { ... } });
 *   });
 *
 * Clés du store (toutes personnalisables ; chemin pointé accepté, validé par
 * JsPath, repli sur la valeur par défaut si invalide ; lecture sûre côté JS,
 * donc un store pas encore initialisé ne lève aucune erreur) :
 *
 *   storeRowsKey       'rows'     chemin des lignes            ex. 'data.items'
 *   storeLoadingKey    'loading'  chemin du booléen de chargement
 *   storeColumnsKey    null       colonnes fournies par le store (sinon PHP) ;
 *                                 normalisées côté JS (type, align, label...)
 *   storeReloadMethod  null       méthode du store appelée par reload()
 *
 *   <x-table id="orders" store="orders" store-rows-key="data.items"
 *            store-loading-key="isLoading" store-reload-method="reload" ... />
 *
 * `store` est facultatif (sans lui : mode valeurs PHP). Un `store` fourni mais
 * invalide (vide, espaces, caractères interdits) lève une ViewException : on
 * ne génère jamais de JS cassé.
 *
 * Dans les deux cas, chaque tableau s'enregistre dans le store global
 * `Alpine.store('tables')` : n'importe quel bouton de la page peut le piloter
 * ($store.tables.get('orders').search = 'abc', .selectedRows, .exportCsv()...).
 *
 * ── Colonnes (`columns`, ou `headers` pour l'ancien format) ──────────────
 * Une colonne est une chaîne (libellé) ou un tableau :
 *   key        clé dans la ligne ; chemin pointé accepté ('customer.name')
 *   label      libellé (échappé)
 *   type       text (défaut) | number | currency | date | datetime | boolean |
 *              badge | link | html
 *   sortable   true|false (défaut : prop `sortable` du composant)
 *   align      left | center | right (défaut : right pour number/currency)
 *   width      longueur CSS ('8rem', '20%')
 *   hidden     true : masquée au départ (réactivable via le menu Colonnes)
 *   hideable   false : absente du menu Colonnes
 *   hideBelow  sm|md|lg|xl : masquée sous ce breakpoint
 *   filterable true + filter text|select (+ options [...]) : filtre par colonne
 *   searchable false : exclue de la recherche globale
 *   exportable false : exclue de l'export CSV
 *   nowrap, truncate, class, headerClass, cellClass
 *   url        (ancien format) l'en-tête devient un lien de tri côté serveur
 *   decimals   (number/currency) nombre de décimales
 *   currency   (currency) code ISO, défaut : prop `currency`
 *   variants   (badge) ['paid' => 'success', 'late' => 'danger', ...]
 *   labels     (badge) ['paid' => 'Payée', ...]
 *   href       (link) gabarit d'URL : '/commandes/{id}'
 *   passed     true : colonne retirée
 *
 * ── Lignes (`rows`) ──────────────────────────────────────────────────────
 * Tableaux associatifs ['id' => 1, 'name' => '...'], objets (toArray()),
 * Traversable, ou ancien format en listes de cellules (mappées sur l'ordre
 * des colonnes). Une cellule est un scalaire (ÉCHAPPÉ) ou un tableau
 * ['text'|'value', 'html' (HTML de confiance), 'url', 'variant', 'class', 'title'].
 * Clés spéciales d'une ligne : `_class` (classes en plus).
 *
 * ── Propriétés ───────────────────────────────────────────────────────────
 * id, store, rowKey ('id'), columns, rows, caption, label (aria-label),
 * variant (card|plain), striped, hover, bordered, compact / density,
 * searchable, searchKeys, sortable, sort ('name' | 'name:desc'),
 * pageSize (0 = pas de pagination), pageSizes, selectable, rowClickable,
 * columnToggle, densityToggle, exportable, exportName, csvSeparator,
 * stickyHeader, maxHeight, loading, persist (mémorise densité, colonnes et
 * taille de page dans localStorage), locale ('fr-FR'), currency ('EUR'),
 * emptyMessage, noResultsMessage, labels (textes UI), classes (zones : root,
 * shell, toolbar, actions, bulk, caption, table, thead, th, tr, td, tfoot,
 * footer), attributes, storeRowsKey, storeLoadingKey, storeColumnsKey,
 * storeReloadMethod, storeSearchMethod, storeSortMethod, storeFilterMethod,
 * storePageMethod, storeQueryMethod, storeTotalKey, storeErrorKey,
 * searchDebounce, storeAutoload.
 *
 * ── Slots ────────────────────────────────────────────────────────────────
 * Syntaxe : <x-slot:nom>...</x-slot:nom>. Le contenu est du HTML DE CONFIANCE
 * (non échappé) et vit dans le scope Alpine du tableau : x-text="selectedCount"
 * ou @click="exportCsv()" y fonctionnent. Slot absent (ou vide) = rendu par
 * défaut ; slot présent = il REMPLACE la zone, sauf slots additifs (*).
 *
 *   caption        <caption> : texte inline, remplace la prop `caption`
 *   colgroup       <colgroup> : <col> à largeurs fixes
 *   thead-before*  <tr> ajoutés avant la ligne d'en-tête (groupes de colonnes)
 *   thead          remplace TOUT l'en-tête, case « tout sélectionner » incluse
 *                  (avec `selectable`, prévoir <th><input type="checkbox"
 *                  @click="togglePage()" :checked="allPageSelected"></th>)
 *   thead-after*   <tr> ajoutés après la ligne d'en-tête (totaux, sous-titres)
 *   tbody          remplace le contenu du <tbody> (uniquement des <tr>) : le
 *                  slot gère lui-même la boucle, p. ex.
 *                  <template x-for="row in pageRows" :key="rowId(row)">…
 *   row            gabarit PAR LIGNE, dans le x-for : fournir les <td> ; la
 *                  case de sélection reste gérée par le composant.
 *                  Scope : row, index, columns, visibleColumns
 *   cell-{key}     gabarit PAR COLONNE (ex. <x-slot:cell-status>), prioritaire
 *                  sur `type` ; UN SEUL élément racine ; scope : row, index, col
 *   tfoot          <tr> de totaux sous le <tbody>
 *   empty          état vide (aucune donnée)
 *   error          état d'erreur (remplace l'état vide quand `error` est non vide ;
 *                  prévoir un bouton @click="reload()")
 *   loading        remplace le squelette de chargement (contenu d'une cellule)
 *   toolbar        barre d'outils, à gauche après la recherche
 *   actions        barre d'outils, à droite à côté des contrôles intégrés
 *   bulk           barre affichée quand des lignes sont sélectionnées
 *   footer         pied de carte, à côté de la pagination
 *   pagination     remplace la pagination intégrée (ex. <x-pagination
 *                  type="store" store="orders">, pointé sur le store de données)
 *
 * Variables/méthodes du scope Alpine utilisables dans les slots :
 *   rows, filteredRows, sortedRows, pageRows, total, page, lastPage,
 *   columns, visibleColumns, isVisible(col), isLoading, search, density,
 *   selectedRows, selectedCount, allPageSelected, isSelected(row),
 *   toggleRow(row), togglePage(), clearSelection(), sortBy(col), reload(),
 *   exportCsv(), display(row, col), cell(row, col), rowId(row),
 *   error, hasActiveFilters, isRemote(feature) ('search'|'sort'|'filter'|'page').
 * Le slot `loading` est aussi un nom de prop (booléen) : l'écrire en slot ne
 * l'active pas, il ne fait que personnaliser l'affichage.
 *
 * Exemple :
 *
 *   <x-table id="orders" store="orders" :columns="$columns" searchable>
 *       <x-slot:actions>
 *           <x-button variant="secondary" @click="reload()">Actualiser</x-button>
 *       </x-slot:actions>
 *       <x-slot:cell-status><span x-text="row.status" class="font-medium"></span></x-slot:cell-status>
 *       <x-slot:empty>Aucune commande pour le moment.</x-slot:empty>
 *   </x-table>
 *
 * Pagination : locale par défaut (pageSize/pageSizes). Elle peut être déléguée
 * au store (storePageMethod / storeQueryMethod, voir ci-dessous) ; le slot
 * `pagination` reste disponible pour un composant de pagination externe.
 *
 * ── Fonctionnalités locales OU déléguées au store ────────────────────────
 * Par défaut, recherche, filtres par colonne, tri et pagination sont calculés
 * dans le navigateur. Chacune peut être déléguée à une méthode du store : le
 * tableau n'applique alors PLUS sa propre logique pour cette fonctionnalité, il
 * appelle la méthode, qui met à jour `rows` (et `total`) à sa façon (serveur,
 * index en mémoire, Web Worker...). Le tableau garde l'UI et l'état (texte
 * saisi, colonne triée, page, filtres) ; le store exécute.
 *
 *   storeSearchMethod  null  recherche (après `searchDebounce`)
 *   storeSortMethod    null  clic sur un en-tête
 *   storeFilterMethod  null  changement d'un filtre de colonne
 *   storePageMethod    null  changement de page ou de taille de page
 *   storeQueryMethod   null  méthode UNIQUE appelée pour tout changement
 *   storeTotalKey      null  chemin du nombre total de résultats (pagination déléguée)
 *   storeErrorKey      null  chemin d'une erreur exposée par le store
 *   searchDebounce     300   délai en ms (0 à 2000) avant l'appel en recherche déléguée
 *   storeAutoload      false appelle storeQueryMethod (sinon storeReloadMethod) à l'initialisation
 *
 * Résolution, par fonctionnalité : méthode spécifique si présente, sinon
 * storeQueryMethod si présente, sinon local. Les méthodes exigent `store`
 * (sinon ViewException). Un nom invalide (JsPath) est ignoré : la fonctionnalité
 * reste locale. Déléguer n'active rien : `searchable`, `sortable`, colonnes
 * `filterable` et `pageSize` décident toujours si l'interface existe.
 *
 * Cohérence : pagination déléguée ⇒ tri ET filtres délégués aussi (sinon ils ne
 * porteraient que sur la page courante) ; sinon ViewException. Recherche locale
 * + pagination locale + tri serveur est permis. NB : avec une pagination
 * déléguée, pensez à déléguer aussi la recherche, sans quoi elle ne porte que
 * sur la page chargée.
 *
 * Contrat d'appel (ctx, objet figé, identique pour toutes les méthodes) :
 *   { id, search, sort: { key, dir }, filters: { colKey: 'valeur' }, page (1-based),
 *     pageSize, signal (AbortSignal annulé si une requête plus récente part),
 *     reason: 'search'|'sort'|'filter'|'page'|'pageSize'|'reload'|'init' }
 *   search(query, ctx)  sort(key, dir, ctx)  filter(filters, ctx)
 *   page(page, pageSize, ctx)  query(ctx)
 * `filters` ne contient que les filtres non vides ; `search` est rogné.
 * Un changement qui remet la page à 1 (recherche, tri, filtre) ne produit
 * qu'UN appel (coalescé dans le même tick).
 *
 * La méthode met à jour le store (this.rows = ..., this.total = ...) : le
 * tableau relit via ses getters. Si elle renvoie une Promise, `isLoading` reste
 * vrai tant qu'elle est en cours (en plus de storeLoadingKey) ; un rejet (hors
 * AbortError) renseigne `error` et émet `table-error`. Seule la DERNIÈRE requête
 * met à jour l'état de chargement/erreur ; le store doit lui-même ne pas
 * écraser ses données avec une réponse périmée (ctx.signal l'y aide).
 *
 *   <x-table id="orders" store="orders" store-rows-key="data.items"
 *            store-total-key="data.total" store-query-method="query"
 *            store-autoload :columns="$columns" searchable sortable :page-size="25" />
 *
 *   Alpine.store('orders', {
 *       data: { items: [], total: 0 },
 *       async query(ctx) {
 *           const res = await fetch('/api/orders?q=' + encodeURIComponent(ctx.search)
 *               + '&page=' + ctx.page + '&per_page=' + ctx.pageSize, { signal: ctx.signal });
 *           this.data = await res.json();   // { items: [...], total: 1234 }
 *       },
 *   });
 *
 * Limites en pagination déléguée : la sélection et l'export CSV ne portent que
 * sur les lignes actuellement chargées ; « Sélectionner les N résultats » est
 * masqué. La taille de page persistée (`persist`) relance un appel au restore.
 *
 * ── Évènements (sur la racine, bullent) ──────────────────────────────────
 * table-sort, table-page, table-selection, table-row-click, table-error ;
 * detail.id = id du tableau. Ils sont émis que la fonctionnalité soit locale ou
 * déléguée. table-error : detail { id, reason, error }.
 */
class Table extends Component
{
    private const VARIANTS = ['card', 'plain'];
    private const DENSITIES = ['comfortable', 'compact'];
    private const TYPES = ['text', 'number', 'currency', 'date', 'datetime', 'boolean', 'badge', 'link', 'html'];
    private const DATE_FORMATS = ['date', 'datetime', 'time', 'short', 'long', 'relative'];
    private const ALIGNS = ['left', 'center', 'right'];
    private const BREAKPOINTS = ['sm', 'md', 'lg', 'xl'];
    private const FILTERS = ['text', 'select'];
    private const BADGE_VARIANTS = ['default', 'success', 'warning', 'danger', 'info', 'neutral'];
    private const SAFE_URL_SCHEMES = ['http', 'https', 'mailto', 'tel'];
    private const MOBILE_MODES = ['show', 'hide', 'title', 'more'];
    private const RESPONSIVE_MODES = ['scroll', 'stack'];
    /** Largeur max (media query max-width) en dessous de laquelle les lignes deviennent des cartes. */
    private const STACK_MAX_WIDTH = [
        'sm' => '639.98px',
        'md' => '767.98px',
        'lg' => '1023.98px',
        'xl' => '1279.98px',
    ];
    private const MAX_DEPTH = 6;
    private const SLOTS = [
        'caption',
        'colgroup',
        'thead-before',
        'thead',
        'thead-after',
        'tbody',
        'row',
        'tfoot',
        'empty',
        'error',
        'loading',
        'toolbar',
        'actions',
        'bulk',
        'footer',
        'pagination',
    ];

    private const DEFAULT_LABELS = [
        'region' => 'Tableau de données',
        'search' => 'Rechercher dans le tableau',
        'searchPlaceholder' => 'Rechercher…',
        'columns' => 'Colonnes',
        'densityCompact' => 'Passer en affichage compact',
        'densityComfortable' => 'Passer en affichage confortable',
        'export' => 'Exporter en CSV',
        'filters' => 'Filtres',
        'filterAll' => 'Tous',
        'filterPlaceholder' => 'Filtrer…',
        'empty' => 'Aucune donnée à afficher',
        'noResults' => 'Aucun résultat ne correspond à votre recherche',
        'reset' => 'Réinitialiser les filtres',
        'loading' => 'Chargement des données…',
        'error' => 'Impossible de charger les données',
        'retry' => 'Réessayer',
        'selectPage' => 'Sélectionner toutes les lignes de la page',
        'selectRow' => 'Sélectionner la ligne',
        'selectedCount' => '{n} ligne(s) sélectionnée(s)',
        'selectAllResults' => 'Sélectionner les {total} résultats',
        'clearSelection' => 'Effacer la sélection',
        'summary' => '{from}–{to} sur {total}',
        'summaryEmpty' => '0 résultat',
        'perPage' => 'Lignes par page',
        'prev' => 'Page précédente',
        'next' => 'Page suivante',
        'page' => 'Page {page}',
        'pagination' => 'Pagination',
        'sortBy' => 'Trier par {label}',
        'yes' => 'Oui',
        'no' => 'Non',
        'selectAllShort' => 'Tout sélectionner',
        'sortPlaceholder' => 'Trier par…',
        'sortAsc' => 'Ordre croissant',
        'sortDesc' => 'Ordre décroissant',
        'showMore' => 'Voir plus',
        'showLess' => 'Voir moins',
        'pageOf' => '{page} / {last}',
    ];

    private static int $instances = 0;

    protected function getViewName(): string
    {
        return 'components.table';
    }

    protected function getViewData(): array
    {
        $data = $this->data;

        $attributes = $this->arr($data['attributes'] ?? null);
        $id = $this->resolveId($data['id'] ?? $attributes['id'] ?? null);
        $extraClass = trim(implode(' ', array_filter([
            (string) ($data['class'] ?? ''),
            (string) ($attributes['class'] ?? ''),
        ])));
        $rootAttributes = $this->attributesToString($attributes, ['id', 'class', 'x-data', 'x-cloak']);

        $store = $this->storeName($data['store'] ?? null);
        $storeRowsKey = JsPath::sanitize($data['storeRowsKey'] ?? null, 'rows');
        $storeLoadingKey = JsPath::sanitize($data['storeLoadingKey'] ?? null, 'loading');
        $storeColumnsKey = JsPath::sanitizeOrNull($data['storeColumnsKey'] ?? null);
        $storeReloadMethod = JsPath::sanitizeOrNull($data['storeReloadMethod'] ?? null);
        $storeTotalKey = JsPath::sanitizeOrNull($data['storeTotalKey'] ?? null);
        $storeErrorKey = JsPath::sanitizeOrNull($data['storeErrorKey'] ?? null);

        // Délégation au store : nom invalide => null => la fonctionnalité reste locale.
        $remote = [
            'search' => JsPath::sanitizeOrNull($data['storeSearchMethod'] ?? null),
            'sort' => JsPath::sanitizeOrNull($data['storeSortMethod'] ?? null),
            'filter' => JsPath::sanitizeOrNull($data['storeFilterMethod'] ?? null),
            'page' => JsPath::sanitizeOrNull($data['storePageMethod'] ?? null),
            'query' => JsPath::sanitizeOrNull($data['storeQueryMethod'] ?? null),
        ];
        $this->assertRemoteIsConsistent($remote, $store);
        $searchDebounce = min(2000, max(0, (int) ($data['searchDebounce'] ?? 300)));
        $autoload = $store !== null && $this->toBool($data['storeAutoload'] ?? null, false);
        $variant = $this->pick($data['variant'] ?? null, self::VARIANTS, 'card');
        $density = $this->toBool($data['compact'] ?? null, false)
            ? 'compact'
            : $this->pick($data['density'] ?? null, self::DENSITIES, 'comfortable');
        $responsive = $this->pick($data['responsive'] ?? null, self::RESPONSIVE_MODES, 'scroll');
        $stackBelow = $this->pick($data['stackBelow'] ?? null, array_keys(self::STACK_MAX_WIDTH), 'md');
        $stack = $responsive === 'stack';
        // --- Lignes et colonnes ------------------------------------------
        $rows = $store === null ? $this->toRowArrays($data['rows'] ?? null) : [];
        $columns = $this->normalizeColumns(
            $data['columns'] ?? $data['headers'] ?? null,
            $rows,
            $this->toBool($data['sortable'] ?? null, false),
            $this->arr($data['searchKeys'] ?? null)
        );
        $rows = $this->alignRows($rows, $columns);

        $pageSize = min(1000, max(0, (int) ($data['pageSize'] ?? 0)));
        $pageSizes = array_values(array_unique(array_filter(
            array_map('intval', $this->arr($data['pageSizes'] ?? null) ?: [10, 25, 50, 100]),
            static fn(int $n): bool => $n > 0 && $n <= 1000
        )));
        if ($pageSize > 0 && !in_array($pageSize, $pageSizes, true)) {
            $pageSizes[] = $pageSize;
        }
        sort($pageSizes);

        $selectable = $this->toBool($data['selectable'] ?? null, false);
        $searchable = $this->toBool($data['searchable'] ?? null, false);
        $columnToggle = $this->toBool($data['columnToggle'] ?? null, false);
        $densityToggle = $this->toBool($data['densityToggle'] ?? null, false);
        $exportable = $this->toBool($data['exportable'] ?? null, false);
        $hasFilterable = array_filter($columns, static fn(array $c): bool => $c['filterable']) !== [];

        // --- Slots (HTML de confiance) --------------------------------------
        $slotsHtml = [];
        foreach (self::SLOTS as $name) {
            $html = $this->slotHtml($name);
            if ($html !== null) {
                $slotsHtml[$name] = $html;
            }
        }
        $cellSlots = [];
        foreach ($columns as $column) {
            $html = $this->slotHtml('cell-' . $column['key']);
            if ($html !== null) {
                $cellSlots[$column['key']] = $html;
            }
        }
        $hasToolbar = $searchable || $columnToggle || $densityToggle || $exportable || $hasFilterable
            || isset($slotsHtml['toolbar']) || isset($slotsHtml['actions']);

        // `loading` est à la fois une prop booléenne et un nom de slot.
        $loading = ($data['loading'] ?? null) instanceof Slot ? false : $this->toBool($data['loading'] ?? null, false);

        // --- Textes -------------------------------------------------------
        $labels = self::DEFAULT_LABELS;
        foreach ($this->arr($data['labels'] ?? null) as $k => $v) {
            if (isset($labels[$k]) && is_string($v) && $v !== '') {
                $labels[$k] = $v;
            }
        }
        if (is_string($data['emptyMessage'] ?? null) && $data['emptyMessage'] !== '') {
            $labels['empty'] = $data['emptyMessage'];
        }
        if (is_string($data['noResultsMessage'] ?? null) && $data['noResultsMessage'] !== '') {
            $labels['noResults'] = $data['noResultsMessage'];
        }
        $caption = isset($data['caption']) && is_scalar($data['caption']) && (string) $data['caption'] !== ''
            ? (string) $data['caption']
            : null;
        if (is_string($data['label'] ?? null) && $data['label'] !== '') {
            $labels['region'] = $data['label'];
        } elseif ($caption !== null) {
            $labels['region'] = $caption;
        }

        $classes = [];
        foreach ($this->arr($data['classes'] ?? null) as $zone => $value) {
            if (is_string($zone) && is_string($value)) {
                $classes[$zone] = $value;
            }
        }

        $exportName = trim((string) preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) ($data['exportName'] ?? $id)), '-');
        $separator = ($data['csvSeparator'] ?? ';') === ',' ? ',' : ';';

        $config = [
            'id' => $id,
            'store' => $store,
            'storeRowsKey' => $storeRowsKey,
            'storeLoadingKey' => $storeLoadingKey,
            'storeColumnsKey' => $storeColumnsKey,
            'storeReloadMethod' => $storeReloadMethod,
            'remote' => $remote,
            'storeTotalKey' => $storeTotalKey,
            'storeErrorKey' => $storeErrorKey,
            'searchDebounce' => $searchDebounce,
            'autoload' => $autoload,
            'cellSlotKeys' => array_keys($cellSlots),
            'rowKey' => is_string($data['rowKey'] ?? null) && $data['rowKey'] !== '' ? $data['rowKey'] : 'id',
            'columns' => $columns,
            'rows' => $rows,
            'sort' => $this->parseSort($data['sort'] ?? null, $columns),
            'sortable' => $this->toBool($data['sortable'] ?? null, false),
            'pageSize' => $pageSize,
            'pageSizes' => $pageSizes,
            'selectable' => $selectable,
            'rowClickable' => $this->toBool($data['rowClickable'] ?? null, false),
            'persist' => $this->toBool($data['persist'] ?? null, false),
            'density' => $density,
            'responsive' => $responsive,
            'stackBelow' => $stackBelow,
            'locale' => $this->locale($data['locale'] ?? null),
            'currency' => $this->currency($data['currency'] ?? null),
            'loading' => $loading,
            'csvSeparator' => $separator,
            'exportName' => $exportName !== '' ? $exportName : 'export',
            'labels' => $labels,
        ];

        return array_merge($data, [
            'id' => $id,
            'store' => $store,
            'storeRowsKey' => $storeRowsKey,
            'storeLoadingKey' => $storeLoadingKey,
            'storeColumnsKey' => $storeColumnsKey,
            'storeReloadMethod' => $storeReloadMethod,
            'storeTotalKey' => $storeTotalKey,
            'storeErrorKey' => $storeErrorKey,
            'loading' => $loading,
            'slotsHtml' => $slotsHtml,
            'cellSlots' => $cellSlots,
            'hasToolbar' => $hasToolbar,
            'variant' => $variant,
            'columns' => $columns,
            'rows' => $rows,
            'caption' => $caption,
            'striped' => $this->toBool($data['striped'] ?? null, true),
            'hover' => $this->toBool($data['hover'] ?? null, true),
            'bordered' => $this->toBool($data['bordered'] ?? null, false),
            'density' => $density,
            'searchable' => $searchable,
            'selectable' => $selectable,
            'paginated' => $pageSize > 0,
            'pageSize' => $pageSize,
            'columnToggle' => $columnToggle,
            'densityToggle' => $densityToggle,
            'exportable' => $exportable,
            'hasFilterable' => $hasFilterable,
            'stickyHeader' => $this->toBool($data['stickyHeader'] ?? null, false),
            'maxHeight' => $this->cssLength($data['maxHeight'] ?? null),
            'labels' => $labels,
            'classes' => $classes,
            'extraClass' => $extraClass,
            'rootAttributes' => $rootAttributes,
            'config' => $config,
            'attrs' => fn(array $attrs, array $except = []): string => $this->attributesToString($attrs, $except),
            'stack' => $stack,
            'stackMaxWidth' => self::STACK_MAX_WIDTH[$stackBelow],
            'sortableAny' => $this->toBool($data['sortable'] ?? null, false)
                || array_filter($columns, static fn(array $c): bool => $c['sortable']) !== [],
        ]);
    }

    // ------------------------------------------------------------------
    // Colonnes
    // ------------------------------------------------------------------

    /** @return list<array<string, mixed>> */
    private function normalizeColumns(mixed $columns, array $rows, bool $defaultSortable, array $searchKeys): array
    {
        $source = is_array($columns) ? array_values($columns) : [];

        // Pas de colonnes déclarées : on les déduit des clés de la première ligne associative.
        if ($source === [] && $rows !== []) {
            $first = reset($rows);
            if (is_array($first) && !array_is_list($first)) {
                foreach (array_keys($first) as $k) {
                    if (is_string($k) && $k !== '' && $k[0] !== '_') {
                        $source[] = ['key' => $k, 'label' => $this->humanize($k)];
                    }
                }
            }
        }

        $searchKeys = array_values(array_filter($searchKeys, 'is_string'));
        $out = [];
        $seen = [];

        foreach ($source as $i => $raw) {
            if (is_scalar($raw)) {
                $raw = ['label' => (string) $raw];
            }
            if (!is_array($raw) || $this->toBool($raw['passed'] ?? null, false)) {
                continue;
            }
            if (array_key_exists('visible', $raw) && !$this->toBool($raw['visible'], true)) {
                continue;
            }

            $label = isset($raw['label']) && is_scalar($raw['label']) ? (string) $raw['label'] : '';
            $key = isset($raw['key']) && is_scalar($raw['key']) && (string) $raw['key'] !== ''
                ? (string) $raw['key']
                : ($this->slug($label) ?: 'col' . $i);
            while (isset($seen[$key])) {
                $key .= '_' . $i;
            }
            $seen[$key] = true;

            $type = $this->pick($raw['type'] ?? null, self::TYPES, 'text');
            $numeric = in_array($type, ['number', 'currency'], true);
            // `format` (alias `formated`) : preset de date ou tableau d'options Intl.
            $rawFormat = $raw['format'] ?? $raw['formated'] ?? null;
            $format = null;
            if (is_string($rawFormat) && in_array($rawFormat, self::DATE_FORMATS, true)) {
                $format = $rawFormat;
            } elseif (is_array($rawFormat)) {
                $format = $this->dateOptions($rawFormat);
            }
            // Sans type explicite, le format le déduit (tri et filtre restent corrects).
            if ($format !== null && !in_array($raw['type'] ?? null, self::TYPES, true)) {
                $type = in_array($format, ['date', 'short', 'long'], true) ? 'date' : 'datetime';
                $numeric = false;
            }
            $url = $this->safeUrl($raw['url'] ?? null);

            $variants = [];
            foreach ($this->arr($raw['variants'] ?? null) as $value => $variant) {
                if (is_scalar($value) && in_array($variant, self::BADGE_VARIANTS, true)) {
                    $variants[(string) $value] = $variant;
                }
            }
            $badgeLabels = [];
            foreach ($this->arr($raw['labels'] ?? null) as $value => $text) {
                if (is_scalar($value) && is_scalar($text)) {
                    $badgeLabels[(string) $value] = (string) $text;
                }
            }
            $options = [];
            foreach ($this->arr($raw['options'] ?? null) as $option) {
                if (is_scalar($option) && (string) $option !== '') {
                    $options[] = (string) $option;
                }
            }

            $out[] = [
                'key' => $key,
                'label' => $label !== '' ? $label : $this->humanize($key),
                'type' => $type,
                'format' => $format,
                'sortable' => array_key_exists('sortable', $raw) ? $this->toBool($raw['sortable'], false) : $defaultSortable,
                'align' => $this->pick($raw['align'] ?? null, self::ALIGNS, $numeric ? 'right' : 'left'),
                'width' => $this->cssLength($raw['width'] ?? null),
                'hidden' => $this->toBool($raw['hidden'] ?? null, false),
                'hideable' => $this->toBool($raw['hideable'] ?? null, true),
                'hideBelow' => in_array($raw['hideBelow'] ?? null, self::BREAKPOINTS, true) ? $raw['hideBelow'] : null,
                'mobile' => $this->pick($raw['mobile'] ?? null, self::MOBILE_MODES, 'show'),
                'mobileLabel' => $this->toBool($raw['mobileLabel'] ?? null, true),
                'filterable' => $this->toBool($raw['filterable'] ?? null, false),
                'filter' => $this->pick($raw['filter'] ?? null, self::FILTERS, 'text'),
                'options' => $options,
                'searchable' => $searchKeys === []
                    ? $this->toBool($raw['searchable'] ?? null, true)
                    : in_array($key, $searchKeys, true),
                'exportable' => $this->toBool($raw['exportable'] ?? null, true),
                'nowrap' => $this->toBool($raw['nowrap'] ?? null, false),
                'truncate' => $this->toBool($raw['truncate'] ?? null, false),
                'class' => trim((string) ($raw['class'] ?? '')),
                'headerClass' => trim((string) ($raw['headerClass'] ?? '')),
                'cellClass' => trim((string) ($raw['cellClass'] ?? '')),
                'url' => $url,
                'decimals' => isset($raw['decimals']) && is_numeric($raw['decimals']) ? max(0, min(10, (int) $raw['decimals'])) : null,
                'currency' => isset($raw['currency']) ? $this->currency($raw['currency']) : null,
                'variants' => $variants,
                'labels' => $badgeLabels,
                'href' => isset($raw['href']) && is_string($raw['href']) ? $raw['href'] : null,
            ];
        }

        return $out;
    }
    /** @return array<string, string|bool>|null */
    private function dateOptions(array $options): ?array
    {
        $allowed = [
            'dateStyle' => ['full', 'long', 'medium', 'short'],
            'timeStyle' => ['full', 'long', 'medium', 'short'],
            'weekday' => ['long', 'short', 'narrow'],
            'year' => ['numeric', '2-digit'],
            'month' => ['numeric', '2-digit', 'long', 'short', 'narrow'],
            'day' => ['numeric', '2-digit'],
            'hour' => ['numeric', '2-digit'],
            'minute' => ['numeric', '2-digit'],
            'second' => ['numeric', '2-digit'],
        ];

        $out = [];
        foreach ($allowed as $name => $values) {
            if (isset($options[$name]) && in_array($options[$name], $values, true)) {
                $out[$name] = $options[$name];
            }
        }
        if (array_key_exists('hour12', $options)) {
            $out['hour12'] = $this->toBool($options['hour12'], false);
        }

        return $out === [] ? null : $out;
    }
    // ------------------------------------------------------------------
    // Lignes
    // ------------------------------------------------------------------

    /** Convertit lignes/objets/Traversable en tableaux de scalaires (JSON-safe). */
    private function toRowArrays(mixed $rows): array
    {
        if ($rows instanceof \Traversable) {
            $rows = iterator_to_array($rows, false);
        }
        if (!is_array($rows)) {
            return [];
        }

        $out = [];
        foreach ($rows as $row) {
            $row = $this->scalarize($row);
            if (is_array($row)) {
                $out[] = $row;
            }
        }

        return $out;
    }

    /** Ancien format : une ligne en liste de cellules est rattachée aux clés des colonnes, dans l'ordre. */
    private function alignRows(array $rows, array $columns): array
    {
        if ($columns === []) {
            return $rows;
        }

        $keys = array_column($columns, 'key');
        foreach ($rows as $i => $row) {
            if (array_is_list($row)) {
                $assoc = [];
                foreach ($keys as $pos => $key) {
                    $assoc[$key] = $row[$pos] ?? null;
                }
                $rows[$i] = $assoc;
            }
        }

        return $rows;
    }

    private function scalarize(mixed $value, int $depth = 0): mixed
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format(\DATE_ATOM);
        }
        if ($value instanceof \BackedEnum) {
            return $value->value;
        }
        if ($value instanceof \UnitEnum) {
            return $value->name;
        }
        if ($value instanceof \Stringable) {
            return (string) $value;
        }
        if ($value instanceof \JsonSerializable) {
            $value = $value->jsonSerialize();
        } elseif (is_object($value)) {
            $value = method_exists($value, 'toArray') ? $value->toArray() : get_object_vars($value);
        }

        if (is_array($value)) {
            if ($depth >= self::MAX_DEPTH) {
                return null;
            }
            $out = [];
            foreach ($value as $k => $v) {
                $out[$k] = $this->scalarize($v, $depth + 1);
            }

            return $out;
        }

        if (is_float($value) && !is_finite($value)) {
            return null;
        }

        return is_scalar($value) || $value === null ? $value : null;
    }

    private function parseSort(mixed $sort, array $columns): array
    {
        $key = null;
        $dir = 'asc';

        if (is_string($sort) && $sort !== '') {
            [$key, $d] = array_pad(explode(':', $sort, 2), 2, 'asc');
            $dir = strtolower(trim($d)) === 'desc' ? 'desc' : 'asc';
        } elseif (is_array($sort)) {
            $key = isset($sort['key']) ? (string) $sort['key'] : null;
            $dir = strtolower((string) ($sort['dir'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';
        }

        if ($key !== null && !in_array(trim($key), array_column($columns, 'key'), true)) {
            $key = null;
        }

        return ['key' => $key === null ? null : trim($key), 'dir' => $dir];
    }

    // ------------------------------------------------------------------
    // Utilitaires
    // ------------------------------------------------------------------

    private function resolveId(mixed $id): string
    {
        $id = is_scalar($id) ? trim((string) preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) $id), '-') : '';

        return $id !== '' ? $id : 'table-' . (++self::$instances);
    }

    /**
     * Règles de cohérence de la délégation (voir docblock) :
     * 1) une méthode déléguée exige le mode store ;
     * 2) pagination déléguée => tri et filtres délégués aussi.
     * Un nom de méthode invalide est déjà devenu null : il ne lève jamais.
     *
     * @param array{search: ?string, sort: ?string, filter: ?string, page: ?string, query: ?string} $remote
     */
    private function assertRemoteIsConsistent(array $remote, ?string $store): void
    {
        if ($store === null && array_filter($remote, static fn(?string $m): bool => $m !== null) !== []) {
            throw new \Core\View\ViewException('x-table : les attributs store-*-method (search, sort, filter, page, query) exigent l\'attribut "store".');
        }

        $delegated = static fn(string $feature): bool => $remote[$feature] !== null || $remote['query'] !== null;
        if ($delegated('page') && (!$delegated('sort') || !$delegated('filter'))) {
            throw new \Core\View\ViewException('x-table : une pagination déléguée (store-page-method) exige que le tri et les filtres soient délégués aussi (store-sort-method et store-filter-method, ou store-query-method) : sinon ils ne porteraient que sur la page courante.');
        }
    }

    /** null = mode valeurs PHP ; un nom fourni mais invalide lève une exception (jamais de JS cassé). */
    private function storeName(mixed $name): ?string
    {
        if ($name === null || $name === false) {
            return null;
        }
        if (!is_string($name) || preg_match('/^[A-Za-z_][A-Za-z0-9_-]*$/', $name) !== 1) {
            throw new \Core\View\ViewException('x-table : l\'attribut "store" doit être un nom de store Alpine valide (lettres, chiffres, _ et -).');
        }

        return $name;
    }

    /**
     * Contenu HTML d'un slot nommé, ou null s'il est absent/vide. Le moteur
     * convertit les clés kebab-case en camelCase (cell-status => cellStatus) :
     * on essaie les deux formes.
     */
    private function slotHtml(string $name): ?string
    {
        $camel = lcfirst(str_replace(' ', '', ucwords(str_replace('-', ' ', $name))));

        foreach (array_unique([$name, $camel]) as $candidate) {
            $slots = $this->getSlots($candidate);
            if ($slots !== [] && !$slots[0]->isEmpty()) {
                return $slots[0]->content;
            }
        }

        return null;
    }

    private function locale(mixed $locale): string
    {
        return is_string($locale) && preg_match('/^[a-z]{2,3}(-[A-Za-z0-9]{2,8})*$/', $locale) === 1 ? $locale : 'fr-FR';
    }

    private function currency(mixed $code): string
    {
        return is_string($code) && preg_match('/^[A-Za-z]{3}$/', $code) === 1 ? strtoupper($code) : 'MAD';
    }

    private function humanize(string $key): string
    {
        $text = trim((string) preg_replace('/[_\-.]+|(?<=[a-z])(?=[A-Z])/', ' ', $key));

        return $text === '' ? $key : mb_strtoupper(mb_substr($text, 0, 1)) . mb_substr($text, 1);
    }

    private function slug(string $label): string
    {
        $ascii = function_exists('iconv') ? (string) @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $label) : $label;

        return strtolower(trim((string) preg_replace('/[^A-Za-z0-9]+/', '_', $ascii), '_'));
    }

    /** Longueur CSS validée (px, rem, em, %, vw, vh, ch) ou null. */
    private function cssLength(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^\d+(\.\d+)?(px|rem|em|%|vw|vh|ch)$/', trim($value)) === 1
            ? trim($value)
            : null;
    }

    /** Refuse javascript:, data:, vbscript:... ; accepte chemins relatifs, ancres, http(s), mailto, tel. */
    private function safeUrl(mixed $url): ?string
    {
        if (!is_scalar($url) || trim((string) $url) === '') {
            return null;
        }

        $url = trim((string) $url);
        $probe = (string) preg_replace('/[\x00-\x20]+/', '', $url);

        if (preg_match('/^([a-z][a-z0-9+.\-]*):/i', $probe, $m) === 1 && !in_array(strtolower($m[1]), self::SAFE_URL_SCHEMES, true)) {
            return null;
        }

        return $url;
    }

    /**
     * Attributs HTML sûrs : noms validés, valeurs échappées, null/false
     * ignorés, true => attribut booléen. Les noms Alpine (x-on:click, @click) sont acceptés.
     */
    private function attributesToString(array $attributes, array $except = []): string
    {
        $except = array_map('strtolower', $except);
        $html = [];

        foreach ($attributes as $name => $value) {
            if (!is_string($name) || in_array(strtolower($name), $except, true)) {
                continue;
            }
            if (preg_match('/^[a-zA-Z_:@][a-zA-Z0-9_:.@-]*$/', $name) !== 1) {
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

    private function pick(mixed $value, array $allowed, string $default): string
    {
        return is_string($value) && in_array($value, $allowed, true) ? $value : $default;
    }

    /** Booléen tolérant : accepte true/false, 1/0 et les chaînes "true"/"false"/"0"/"" d'un template. */
    private function toBool(mixed $value, bool $default): bool
    {
        if ($value === null) {
            return $default;
        }
        // Attribut booléen nu dans un template (<x-table searchable />) : chaîne vide => vrai.
        if ($value === '') {
            return true;
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $default;
    }

    private function arr(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }
}
