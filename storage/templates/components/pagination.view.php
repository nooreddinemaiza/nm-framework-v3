<?php 
    $type = $type ?? 'link';
    $isStore = $type === 'store';

    $currentPage = (int) ($currentPage ?? 1);
    $lastPage = (int) ($lastPage ?? 1);
    $perPage = (int) ($perPage ?? 15);
    $total = (int) ($total ?? 0);
    $url = $url ?? '?page=%d';
    $maxVisible = max(1, (int) ($maxVisible ?? 5));
    $showFirstLast = $showFirstLast ?? true;
    $showPrevNext = $showPrevNext ?? true;
    $showSummary = $showSummary ?? false;
    $showLabels = $showLabels ?? false;

    $store = $store ?? null;

    // Les clés/méthode du store sont injectées telles quelles dans du JS
    // (Alpine.store(...).clé). On accepte un identifiant simple ('total')
    // ou un chemin pointé vers une valeur imbriquée ('metaData.total'),
    // pour les stores qui regroupent leurs infos de pagination sous un
    // sous-objet. On valide strictement le format, sinon on retombe sur la
    // convention par défaut plutôt que de générer du JS cassé (ou pire,
    // injectable).
    // Helpers partagés avec Table : voir Core\View\Component\JsPath.
    // read() transforme "metaData.current_page" en "?.metaData?.current_page"
    // (lecture sûre si le store n'est pas encore initialisé).
    $jsPath = static fn(?string $value, string $default): string => \Core\View\Component\JsPath::sanitize($value, $default);
    $readPath = static fn(string $path): string => \Core\View\Component\JsPath::read($path);

    $storePageKey = $jsPath($storePageKey ?? null, 'currentPage');
    $storeLastPageKey = $jsPath($storeLastPageKey ?? null, 'lastPage');
    $storeGoToMethod = $jsPath($storeGoToMethod ?? null, 'goToPage');
    $storeTotalKey = $jsPath($storeTotalKey ?? null, 'total');
    $storePerPageKey = $jsPath($storePerPageKey ?? null, 'perPage');

    if ($isStore && !$store) {
        throw new \Core\View\ViewException('x-pagination type="store" nécessite un attribut "store" (nom du store Alpine ciblé).');
    }

    // En mode lien (SSR), une seule page = rien à afficher. En mode store,
    // c'est le store lui-même qui décide via x-show="last > 1" plus bas,
    // puisque le nombre de pages n'est pas connu côté PHP.
    if (!$isStore && $lastPage <= 1 && !$showSummary) {
        return;
    }

    $isValidAttrName = static fn(string $key): bool => (bool) preg_match('/^[a-zA-Z_:][a-zA-Z0-9_:.-]*$/', $key);

    // --- Couleur de la page active + anneau de focus assorti ---------------
    // Classes Tailwind écrites en toutes lettres (pas de "bg-{$color}-600")
    // pour rester détectables par le scanner de contenu de Tailwind.
    $palette = [
        'indigo' => ['current' => 'bg-indigo-600 text-white shadow-sm dark:bg-indigo-500', 'ring' => 'focus-visible:ring-indigo-500'],
        'blue'   => ['current' => 'bg-blue-600 text-white shadow-sm dark:bg-blue-500', 'ring' => 'focus-visible:ring-blue-500'],
        'green'  => ['current' => 'bg-green-600 text-white shadow-sm dark:bg-green-500', 'ring' => 'focus-visible:ring-green-500'],
        'red'    => ['current' => 'bg-red-600 text-white shadow-sm dark:bg-red-500', 'ring' => 'focus-visible:ring-red-500'],
        'amber'  => ['current' => 'bg-amber-500 text-white shadow-sm dark:bg-amber-400 dark:text-slate-900', 'ring' => 'focus-visible:ring-amber-500'],
        'slate'  => ['current' => 'bg-slate-900 text-white dark:bg-slate-100 dark:text-slate-900', 'ring' => 'focus-visible:ring-slate-500'],
    ];
    $colorConf = $palette[$color ?? 'indigo'] ?? $palette['indigo'];

    // --- Habillage du bouton : transparent au repos (ghost) ou pastille
    // colorée en permanence (chip, façon "bg-gray-100 ... opacity-50" quand
    // désactivé) ---------------------------------------------------------
    $variants = [
        'ghost' => [
            'base' => 'inline-flex h-9 min-w-[2.25rem] items-center justify-center gap-1 rounded-md px-2.5 text-sm font-medium transition-colors duration-150',
            'idle' => 'text-slate-600 hover:bg-slate-100 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-white',
            'disabled' => 'cursor-not-allowed text-slate-300 dark:text-slate-700',
        ],
        'chip' => [
            'base' => 'inline-flex items-center justify-center gap-1 rounded px-3 py-1 text-sm font-medium transition-colors duration-150',
            'idle' => 'bg-gray-100 text-gray-700 hover:bg-gray-200 dark:bg-gray-700 dark:text-gray-300 dark:hover:bg-gray-600',
            'disabled' => 'bg-gray-100 text-gray-700 opacity-50 cursor-not-allowed dark:bg-gray-700 dark:text-gray-300',
        ],
    ];
    $variantConf = $variants[$variant ?? 'ghost'] ?? $variants['ghost'];

    $ring = 'focus-visible:outline-none focus-visible:ring-2 ' . $colorConf['ring'] . ' focus-visible:ring-offset-1 dark:focus-visible:ring-offset-slate-900';
    $idleClass = trim($variantConf['base'] . ' ' . $ring . ' ' . $variantConf['idle']);
    $disabledClass = trim($variantConf['base'] . ' ' . $ring . ' ' . $variantConf['disabled']);
    $currentClass = trim($variantConf['base'] . ' ' . $ring . ' ' . $colorConf['current']);
    $navGap = ($variant ?? 'ghost') === 'chip' ? 'gap-2' : 'gap-1';
    $iconClass = 'h-4 w-4';

    // --- Contenu des boutons première/précédent/suivant/dernière : texte
    // ("Précédent"...) si show-labels, icône + libellé masqué sinon --------
    $icon = static fn(string $paths): string =>
        '<svg class="' . $iconClass . '" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">' . $paths . '</svg>';

    $firstIcon = $icon('<path fill-rule="evenodd" d="M15.707 4.293a1 1 0 010 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414l-5-5a1 1 0 010-1.414l5-5a1 1 0 011.414 0z" clip-rule="evenodd" /><path fill-rule="evenodd" d="M7.707 4.293a1 1 0 010 1.414L3.414 10l4.293 4.293a1 1 0 01-1.414 1.414l-5-5a1 1 0 010-1.414l5-5a1 1 0 011.414 0z" clip-rule="evenodd" />');
    $prevIcon  = $icon('<path fill-rule="evenodd" d="M12.707 4.293a1 1 0 010 1.414L8.414 10l4.293 4.293a1 1 0 01-1.414 1.414l-5-5a1 1 0 010-1.414l5-5a1 1 0 011.414 0z" clip-rule="evenodd" />');
    $nextIcon  = $icon('<path fill-rule="evenodd" d="M7.293 4.293a1 1 0 011.414 0l5 5a1 1 0 010 1.414l-5 5a1 1 0 01-1.414-1.414L11.586 10 7.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd" />');
    $lastIcon  = $icon('<path fill-rule="evenodd" d="M4.293 4.293a1 1 0 011.414 0l5 5a1 1 0 010 1.414l-5 5a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd" /><path fill-rule="evenodd" d="M12.293 4.293a1 1 0 011.414 0l5 5a1 1 0 010 1.414l-5 5a1 1 0 01-1.414-1.414L16.586 10 12.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd" />');

    $firstInner = $showLabels ? 'Première' : '<span class="sr-only">Première</span>' . $firstIcon;
    $prevInner  = $showLabels ? 'Précédent' : '<span class="sr-only">Précédent</span>' . $prevIcon;
    $nextInner  = $showLabels ? 'Suivant' : '<span class="sr-only">Suivant</span>' . $nextIcon;
    $lastInner  = $showLabels ? 'Dernière' : '<span class="sr-only">Dernière</span>' . $lastIcon;

    if (!$isStore) {
        // --- Fenêtre de pages visibles, calculée côté serveur --------------
        $start = (int) max(1, min($currentPage - floor($maxVisible / 2), $lastPage - $maxVisible + 1));
        $end = (int) min($lastPage, $start + $maxVisible - 1);

        $rangeStart = $total > 0 ? (($currentPage - 1) * $perPage) + 1 : 0;
        $rangeEnd = $total > 0 ? min($currentPage * $perPage, $total) : 0;
    }
?>

<div
    @if ($isStore)
        x-data="{
            store: '{{ $store }}',
            maxVisible: {{ $maxVisible }},
            get page() { return Alpine.store(this.store){{ $readPath($storePageKey) }} ?? 1 },
            get last() { return Alpine.store(this.store){{ $readPath($storeLastPageKey) }} ?? 1 },
            get total() { return Alpine.store(this.store){{ $readPath($storeTotalKey) }} ?? null },
            get perPage() { return Alpine.store(this.store){{ $readPath($storePerPageKey) }} ?? null },
            get rangeStart() { return this.total ? ((this.page - 1) * (this.perPage ?? 0)) + 1 : 0 },
            get rangeEnd() { return this.total ? Math.min(this.page * (this.perPage ?? 0), this.total) : 0 },
            get pages() {
                const current = this.page, last = this.last, max = this.maxVisible;
                if (last <= 1) return [];
                let start = Math.max(1, Math.min(current - Math.floor(max / 2), last - max + 1));
                const end = Math.min(last, start + max - 1);
                start = Math.max(1, start);
                return Array.from({ length: end - start + 1 }, (_, i) => start + i);
            },
            go(n) {
                const target = Math.max(1, Math.min(n, this.last));
                const s = Alpine.store(this.store);
                // typeof via optional chaining : ne jette pas si un segment
                // intermédiaire ('metaData', par ex.) n'existe pas encore.
                if (typeof s{{ $readPath($storeGoToMethod) }} === 'function') {
                    s.{{ $storeGoToMethod }}(target);
                } else {
                    s.{{ $storePageKey }} = target;
                }
            }
        }"
    @endif
    class="flex flex-wrap items-center justify-between gap-4"
    @foreach ($attributes ?? [] as $key => $value)
        @if ($isValidAttrName((string) $key))
            {{ $key }}="{{ $value }}"
        @endif
    @endforeach
>
    @if ($showSummary)
        <p class="text-sm text-gray-700 dark:text-gray-300">
            @if ($isStore)
                <template x-if="total !== null && total !== undefined">
                    <span>
                        Affichage de <span x-text="rangeStart"></span> à <span x-text="rangeEnd"></span>
                        sur <span x-text="total"></span> résultat<span x-text="total > 1 ? 's' : ''"></span>
                    </span>
                </template>
            @else
                Affichage de {{ $rangeStart }} à {{ $rangeEnd }} sur {{ $total }} résultat{{ $total > 1 ? 's' : '' }}
            @endif
        </p>
    @endif

    <nav
        aria-label="Pagination"
        class="flex flex-wrap items-center {{ $navGap }}"
        @if ($isStore) x-show="last > 1" x-cloak @endif
    >
        @if ($isStore)
            @if ($showFirstLast)
                <button type="button" @click="go(1)" :disabled="page === 1" :aria-disabled="page === 1" :class="page === 1 ? '{{ $disabledClass }}' : '{{ $idleClass }}'">{!! $firstInner !!}</button>
            @endif

            @if ($showPrevNext)
                <button type="button" @click="go(page - 1)" :disabled="page === 1" :aria-disabled="page === 1" :class="page === 1 ? '{{ $disabledClass }}' : '{{ $idleClass }}'">{!! $prevInner !!}</button>
            @endif

            <template x-for="p in pages" :key="p">
                <button
                    type="button"
                    @click="go(p)"
                    :aria-current="p === page ? 'page' : null"
                    :class="p === page ? '{{ $currentClass }}' : '{{ $idleClass }}'"
                    x-text="p"
                ></button>
            </template>

            @if ($showPrevNext)
                <button type="button" @click="go(page + 1)" :disabled="page === last" :aria-disabled="page === last" :class="page === last ? '{{ $disabledClass }}' : '{{ $idleClass }}'">{!! $nextInner !!}</button>
            @endif

            @if ($showFirstLast)
                <button type="button" @click="go(last)" :disabled="page === last" :aria-disabled="page === last" :class="page === last ? '{{ $disabledClass }}' : '{{ $idleClass }}'">{!! $lastInner !!}</button>
            @endif
        @else
            @if ($showFirstLast)
                <a
                    href="{{ $currentPage === 1 ? '#' : sprintf($url, 1) }}"
                    @if ($currentPage === 1) aria-disabled="true" tabindex="-1" @endif
                    class="{{ $currentPage === 1 ? $disabledClass . ' pointer-events-none' : $idleClass }}"
                >{!! $firstInner !!}</a>
            @endif

            @if ($showPrevNext)
                <a
                    href="{{ $currentPage === 1 ? '#' : sprintf($url, $currentPage - 1) }}"
                    @if ($currentPage === 1) aria-disabled="true" tabindex="-1" @endif
                    class="{{ $currentPage === 1 ? $disabledClass . ' pointer-events-none' : $idleClass }}"
                >{!! $prevInner !!}</a>
            @endif

            @for ($i = $start; $i <= $end; $i++)
                @if ($i === $currentPage)
                    <span aria-current="page" class="{{ $currentClass }}">{{ $i }}</span>
                @else
                    <a href="{{ sprintf($url, $i) }}" class="{{ $idleClass }}">{{ $i }}</a>
                @endif
            @endfor

            @if ($showPrevNext)
                <a
                    href="{{ $currentPage === $lastPage ? '#' : sprintf($url, $currentPage + 1) }}"
                    @if ($currentPage === $lastPage) aria-disabled="true" tabindex="-1" @endif
                    class="{{ $currentPage === $lastPage ? $disabledClass . ' pointer-events-none' : $idleClass }}"
                >{!! $nextInner !!}</a>
            @endif

            @if ($showFirstLast)
                <a
                    href="{{ $currentPage === $lastPage ? '#' : sprintf($url, $lastPage) }}"
                    @if ($currentPage === $lastPage) aria-disabled="true" tabindex="-1" @endif
                    class="{{ $currentPage === $lastPage ? $disabledClass . ' pointer-events-none' : $idleClass }}"
                >{!! $lastInner !!}</a>
            @endif
        @endif
    </nav>
</div>