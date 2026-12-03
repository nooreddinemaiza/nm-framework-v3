{{--
    Tableau de bord — version « console ».
    Palette : slate + teal (principal) + sky (information) + emerald (succès) + amber (attention/chaleur) + red (danger).
    Aucun violet, indigo, rose ou fuchsia.

    Idée forte : la console du haut dessine un vrai électrocardiogramme à partir des commandes des 7 derniers jours.
    Le reste est calme : un « ticket » ambre pour le produit star, un flux d'inventaire en 3 étapes,
    un terminal pour la santé système. Une seule animation d'ouverture (le tracé du pouls).

    Crochets JS conservés : #dashboard-root, [data-dashboard-action], #dashboard-sales,
    [data-orders], [data-stat], [data-chart], [data-chart-mode], [data-count], [data-values], [data-items].
--}}
@php
    $d = $dashboard;
    $hasStockAlert = !empty($d['inventory']['out_of_stock']);
    $orders = $d['sales']['daily_orders'] ?? [];

    $statusLabels = [
        'pending' => 'En attente', 'confirmed' => 'Confirmée', 'processing' => 'En préparation',
        'ready' => 'Prête', 'completed' => 'Terminée', 'cancelled' => 'Annulée',
    ];
    $statusDot = [
        'pending' => 'bg-amber-500', 'confirmed' => 'bg-sky-500', 'processing' => 'bg-teal-500',
        'ready' => 'bg-emerald-500', 'completed' => 'bg-slate-400', 'cancelled' => 'bg-red-500',
    ];
    $toneDot = ['success' => 'bg-emerald-400', 'warning' => 'bg-amber-400', 'danger' => 'bg-red-400', 'neutral' => 'bg-slate-500'];
    $toneTxt = ['success' => 'text-emerald-300', 'warning' => 'text-amber-300', 'danger' => 'text-red-300', 'neutral' => 'text-slate-400'];

    $panel = 'rounded-2xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900';
    $link = 'text-sm font-semibold text-teal-700 underline-offset-4 hover:underline dark:text-teal-300';
    $focus = 'focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-400 focus-visible:ring-offset-2 focus-visible:ring-offset-slate-900';
    $actionIcons = ['new-user' => 'fa-user-plus', 'new-product' => 'fa-box-open', 'new-group' => 'fa-people-group'];

    // Commandes
    $vals = array_map(static fn($o) => (int) $o['orders'], $orders);
    $todayOrders = $vals !== [] ? end($vals) : null;
    $yesterdayOrders = count($vals) >= 2 ? $vals[count($vals) - 2] : null;
    $delta = ($todayOrders !== null && $yesterdayOrders !== null) ? $todayOrders - $yesterdayOrders : null;

    // Sécurité
    $account = $d['account'];
    $secItems = [
        ['label' => 'E-mail vérifié', 'ok' => (bool) $account['email_verified']],
        ['label' => 'Double authentification', 'ok' => (bool) $account['two_factor_enabled']],
        ['label' => 'Compte actif', 'ok' => (bool) $account['active']],
    ];
    $secScore = (int) round(count(array_filter($secItems, static fn($i) => $i['ok'])) / count($secItems) * 100);
    $secTone = $secScore === 100 ? 'text-emerald-600 dark:text-emerald-400' : ($secScore >= 60 ? 'text-amber-600 dark:text-amber-400' : 'text-red-600 dark:text-red-400');

    // Système
    $checks = $d['system']['checks'] ?? [];
    $okChecks = count(array_filter($checks, static fn($c) => $c['tone'] === 'success'));

    // Statuts actifs
    $statusSet = [
        ['key' => 'pending', 'label' => 'En attente', 'bar' => 'bg-amber-400'],
        ['key' => 'confirmed', 'label' => 'Confirmées', 'bar' => 'bg-sky-500'],
        ['key' => 'processing', 'label' => 'En préparation', 'bar' => 'bg-teal-500'],
        ['key' => 'ready', 'label' => 'Prêtes', 'bar' => 'bg-emerald-500'],
    ];
    $statusTotal = 0;
    if ($d['sales']) {
        foreach ($statusSet as $s) {
            $statusTotal += (int) ($d['sales']['status_counts'][$s['key']] ?? 0);
        }
    }

    // Phrase de synthèse
    $summary = [];
    if ($todayOrders !== null) {
        $summary[] = $todayOrders === 0 ? 'Aucune commande pour le moment' : $todayOrders . ' commande' . ($todayOrders > 1 ? 's' : '') . ' aujourd’hui';
    }
    if ($d['inventory']) {
        $summary[] = $hasStockAlert ? 'une rupture à traiter' : 'stock stable';
    }
    $summary[] = $secScore === 100 ? 'compte entièrement protégé' : 'sécurité du compte à compléter';

    // Électrocardiogramme : un battement par jour, hauteur = nombre de commandes
    $W = 640; $H = 120; $base = $H - 22; $pad = 30;
    $n = count($vals);
    $maxV = max(1, ...($vals ?: [0]));
    $ecg = '';
    $ecgDots = [];
    if ($n > 0) {
        $ecg = 'M0,' . $base;
        foreach ($vals as $i => $v) {
            $x = $n > 1 ? $pad + $i * ($W - 2 * $pad) / ($n - 1) : $W / 2;
            $peak = $base - ($v / $maxV) * ($base - 18);
            $ecg .= sprintf(' L%.1f,%d L%.1f,%d L%.1f,%.1f L%.1f,%d L%.1f,%d',
                $x - 16, $base, $x - 8, $base + 5, $x, $peak, $x + 7, $base + 7, $x + 15, $base);
            $ecgDots[] = ['x' => round($x, 1), 'y' => round($peak, 1), 'label' => $orders[$i]['label'] ?? '', 'v' => $v];
        }
        $ecg .= ' L' . $W . ',' . $base;
    }
    $lastDot = $ecgDots !== [] ? end($ecgDots) : null;

    $hasTiles = $d['users'] || $d['catalog'] || $d['groups'];
@endphp
@if(!empty($d['sales']) || !empty($d['catalog']))
    @cdn('scripts','/dashboard/assets/scripts/dashboard.chart.js')
@endif
<style>
    @keyframes dash-ecg { to { stroke-dashoffset: 0 } }
    .dash-ecg-line { stroke-dasharray: 1; stroke-dashoffset: 1; animation: dash-ecg 2.4s cubic-bezier(.4,0,.2,1) .15s forwards }
    @media (prefers-reduced-motion: reduce) {
        .dash-ecg-line { animation: none; stroke-dashoffset: 0 }
    }
</style>
<main
    id="dashboard-root"
    class="relative mx-auto w-full max-w-[90rem] space-y-6 p-4 sm:p-6 lg:p-8"
    data-dashboard-roles="{{ json_encode($d['action_data']['roles'] ?? []) }}"
    data-dashboard-categories="{{ json_encode($d['action_data']['categories'] ?? []) }}"
    data-dashboard-brands="{{ json_encode($d['action_data']['brands'] ?? []) }}"
>
    @if(!empty($isSuperAdmin))
    <section id="admin-onboarding" class="rounded-2xl border border-teal-200 bg-teal-50/80 p-5 dark:border-teal-900/60 dark:bg-teal-950/30">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
            <div>
                <p class="text-xs font-bold uppercase tracking-[0.18em] text-teal-700 dark:text-teal-300">Démarrage administrateur</p>
                <h2 class="mt-1 text-lg font-bold text-slate-950 dark:text-white">Configurer votre application</h2>
                <p class="mt-1 max-w-2xl text-sm leading-6 text-slate-600 dark:text-slate-300">
                    Suivez les réglages essentiels pour mettre en production une plateforme sûre et utilisable.
                </p>
            </div>
            <button type="button" onclick="document.getElementById('admin-onboarding')?.remove();localStorage.setItem('admin-onboarding-hidden','1')"
                class="shrink-0 rounded-lg px-3 py-2 text-sm font-semibold text-slate-600 hover:bg-white/70 dark:text-slate-300 dark:hover:bg-white/5">
                Masquer
            </button>
        </div>
        <ol class="mt-4 grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
            <li><a href="/dashboard/settings/application" class="block rounded-xl border border-white/70 bg-white p-3 text-sm font-semibold text-slate-800 shadow-sm hover:border-teal-300 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">1. Identité et vues</a></li>
            <li><a href="/dashboard/settings/mail" class="block rounded-xl border border-white/70 bg-white p-3 text-sm font-semibold text-slate-800 shadow-sm hover:border-teal-300 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">2. Configurer le courrier</a></li>
            <li><a href="/dashboard/groups" class="block rounded-xl border border-white/70 bg-white p-3 text-sm font-semibold text-slate-800 shadow-sm hover:border-teal-300 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">3. Créer les groupes</a></li>
            <li><a href="/documentation" class="block rounded-xl border border-white/70 bg-white p-3 text-sm font-semibold text-slate-800 shadow-sm hover:border-teal-300 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">4. Lire la documentation</a></li>
        </ol>
    </section>
    <script>
        if (localStorage.getItem('admin-onboarding-hidden') === '1') {
            document.getElementById('admin-onboarding')?.remove();
        }
    </script>
    @endif

    {{-- Papier millimétré en fond --}}
    <div class="pointer-events-none absolute inset-0 -z-10 text-slate-900/[0.05] dark:text-white/[0.04]" aria-hidden="true"
         style="background-image:linear-gradient(currentColor 1px,transparent 1px),linear-gradient(90deg,currentColor 1px,transparent 1px);background-size:32px 32px;-webkit-mask-image:linear-gradient(to bottom,#000,transparent 70%);mask-image:linear-gradient(to bottom,#000,transparent 70%)"></div>

    {{-- ============ 1. CONSOLE : titre + pouls + signaux ============ --}}
    <header class="overflow-hidden rounded-[1.75rem] bg-teal-950 text-white shadow-xl shadow-teal-950/20 ring-1 ring-white/10">
        <div class="grid items-center gap-6 px-6 pb-6 pt-7 sm:px-8 sm:pt-8 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.15fr)] lg:gap-10">
            <div class="min-w-0">
                <p class="flex flex-wrap items-center gap-x-3 gap-y-1.5 text-xs text-teal-200/70">
                    <span class="inline-flex items-center gap-1.5 rounded-md bg-white/10 px-2 py-1 font-semibold text-teal-100 ring-1 ring-inset ring-white/15">
                        <i class="fa-solid fa-shield-halved" aria-hidden="true"></i>{{ $d['role'] ?? 'Administrateur' }}
                    </span>
                    <time datetime="{{ date('Y-m-d') }}">{{ date('d/m/Y') }}</time>
                    @if($hasStockAlert)
                        <a href="#dashboard-alert" class="inline-flex items-center gap-1.5 rounded-md bg-red-500/20 px-2 py-1 font-semibold text-red-200 ring-1 ring-inset ring-red-400/40 hover:bg-red-500/30">
                            <span class="relative flex h-1.5 w-1.5"><span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-red-400 opacity-75 motion-reduce:animate-none"></span><span class="relative inline-flex h-1.5 w-1.5 rounded-full bg-red-400"></span></span>
                            Alerte de stock
                        </a>
                    @endif
                </p>
                <h1 class="mt-4 break-words text-4xl font-black tracking-tighter sm:text-5xl xl:text-6xl">
                    {{ (int) date('G') < 18 ? 'Bonjour' : 'Bonsoir' }}, {{ $user['name'] ?? '' }}.
                </h1>
                <p class="mt-3 max-w-2xl text-base text-teal-100/80 sm:text-lg">{{ ucfirst(implode(', ', $summary)) }}.</p>

            @if(!empty($d['actions']))
                <div class="mt-6 flex flex-wrap gap-2" role="group" aria-label="Actions rapides">
                    @foreach($d['actions'] as $action)
                        <button
                            type="button"
                            data-dashboard-action="{{ $action['key'] }}"
                            class="inline-flex items-center gap-2 rounded-xl px-4 py-2.5 text-sm font-semibold transition {{ $focus }}
                                {{ $loop->first
                                    ? 'bg-white text-teal-950 hover:bg-teal-100'
                                    : 'bg-white/10 text-white ring-1 ring-inset ring-white/20 hover:bg-white/20' }}"
                        >
                            <i class="fa-solid {{ $actionIcons[$action['key']] ?? 'fa-plus' }} text-xs" aria-hidden="true"></i>{{ $action['label'] }}
                        </button>
                    @endforeach
                </div>
            @endif
            </div>

        {{-- Électrocardiogramme des commandes --}}
        @if($n > 0)
            <figure class="min-w-0" aria-label="Pouls des commandes sur 7 jours">
                <svg viewBox="0 0 {{ $W }} {{ $H }}" class="block h-auto w-full overflow-visible" role="img" aria-label="Une pulsation par jour, plus haute quand il y a plus de commandes">
                    <defs>
                        <linearGradient id="dash-ecg-g" x1="0" x2="1" y1="0" y2="0">
                            <stop offset="0%" stop-color="#2dd4bf" stop-opacity=".25"/>
                            <stop offset="60%" stop-color="#38bdf8"/>
                            <stop offset="100%" stop-color="#6ee7b7"/>
                        </linearGradient>
                    </defs>
                    <line x1="0" x2="{{ $W }}" y1="{{ $base }}" y2="{{ $base }}" stroke="#5eead4" stroke-opacity=".12" stroke-dasharray="3 6"/>
                    <path d="{{ $ecg }}" pathLength="1" fill="none" stroke="url(#dash-ecg-g)" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="dash-ecg-line" style="filter:drop-shadow(0 0 6px rgba(56,189,248,.55))"/>
                    @foreach($ecgDots as $dot)
                        <text x="{{ $dot['x'] }}" y="{{ $H - 4 }}" text-anchor="middle" font-size="10" fill="#99f6e4" fill-opacity=".55">{{ $dot['label'] }}</text>
                        @if($dot['v'] > 0)
                            <text x="{{ $dot['x'] }}" y="{{ max(10, $dot['y'] - 8) }}" text-anchor="middle" font-size="11" font-weight="700" fill="#ccfbf1">{{ $dot['v'] }}</text>
                        @endif
                    @endforeach
                    @if($lastDot)
                        <circle cx="{{ $lastDot['x'] }}" cy="{{ $lastDot['y'] }}" r="4" fill="#6ee7b7"/>
                        <circle cx="{{ $lastDot['x'] }}" cy="{{ $lastDot['y'] }}" r="4" fill="none" stroke="#6ee7b7" stroke-width="2" class="animate-ping motion-reduce:hidden" style="transform-origin:{{ $lastDot['x'] }}px {{ $lastDot['y'] }}px;transform-box:fill-box"/>
                    @endif
                </svg>
            </figure>
        @endif
        </div>

        {{-- Signaux --}}
        <div class="grid grid-cols-2 divide-x divide-y divide-white/10 border-t border-white/10 bg-black/20 md:grid-cols-4 md:divide-y-0" aria-label="Pouls de l’activité">
            @if($todayOrders !== null)
                <div class="px-6 py-4 sm:px-8">
                    <p class="text-xs text-teal-200/70">Commandes aujourd’hui</p>
                    <p class="mt-1 flex items-baseline gap-2 text-2xl font-bold tabular-nums">{{ $todayOrders }}
                        @if($delta !== null)
                            <span class="text-xs font-semibold {{ $delta > 0 ? 'text-emerald-300' : ($delta < 0 ? 'text-red-300' : 'text-slate-400') }}">{{ $delta > 0 ? '▲ +' . $delta : ($delta < 0 ? '▼ ' . $delta : '=') }}</span>
                        @endif
                    </p>
                </div>
            @endif
            @if($d['inventory'])
                <div class="px-6 py-4 sm:px-8">
                    <p class="text-xs text-teal-200/70">Stock</p>
                    <p class="mt-1 flex items-center gap-2 text-2xl font-bold {{ $hasStockAlert ? 'text-red-300' : 'text-emerald-300' }}">
                        <i class="fa-solid {{ $hasStockAlert ? 'fa-triangle-exclamation' : 'fa-circle-check' }} text-lg" aria-hidden="true"></i>{{ $hasStockAlert ? 'Rupture' : 'Stable' }}
                    </p>
                </div>
            @endif
            <div class="px-6 py-4 sm:px-8">
                <p class="text-xs text-teal-200/70">Sécurité du compte</p>
                <p class="mt-1 text-2xl font-bold tabular-nums {{ $secScore === 100 ? 'text-emerald-300' : 'text-amber-300' }}">{{ $secScore }}&nbsp;%</p>
            </div>
            @if($d['system'])
                <div class="px-6 py-4 sm:px-8">
                    <p class="text-xs text-teal-200/70">Système</p>
                    <p class="mt-1 text-2xl font-bold tabular-nums {{ $okChecks === count($checks) ? 'text-emerald-300' : 'text-amber-300' }}">{{ $okChecks }}/{{ count($checks) }} <span class="text-xs font-medium text-teal-200/60">OK</span></p>
                </div>
            @elseif($d['users'])
                <div class="px-6 py-4 sm:px-8">
                    <p class="text-xs text-teal-200/70">Utilisateurs</p>
                    <p class="mt-1 text-2xl font-bold tabular-nums">{{ number_format($d['users']['count'], 0, ',', ' ') }}</p>
                </div>
            @endif
        </div>
    </header>

    {{-- ============ 2. ALERTE STOCK (bande hachurée) ============ --}}
    @if($hasStockAlert)
        <section id="dashboard-alert" role="alert" class="relative overflow-hidden rounded-xl border border-red-200 bg-red-50 py-4 pl-8 pr-4 dark:border-red-900/60 dark:bg-red-950/30">
            <span class="absolute inset-y-0 left-0 w-3" style="background:repeating-linear-gradient(135deg,#ef4444 0 6px,#fecaca 6px 12px)" aria-hidden="true"></span>
            <p class="text-sm font-bold text-red-800 dark:text-red-200"><i class="fa-solid fa-triangle-exclamation mr-1.5" aria-hidden="true"></i>Rupture de stock : {{ $d['inventory']['out_of_stock']['product_name'] }}</p>
            <p class="mt-0.5 text-sm text-red-700/90 dark:text-red-300/80">Réf. {{ $d['inventory']['out_of_stock']['sku'] }} · quantité disponible nulle.</p>
        </section>
    @endif

    <div class="grid grid-cols-1 items-start gap-6 lg:grid-cols-3">

            {{-- ============ 3. COMPTEURS ============ --}}
            @if($hasTiles)
                <section aria-label="Indicateurs clés" class="grid grid-cols-1 gap-4 sm:grid-cols-3 lg:order-1 lg:col-span-3">
                    @if($d['users'])
                        <article class="relative overflow-hidden rounded-2xl bg-sky-50 p-5 ring-1 ring-inset ring-sky-200/70 dark:bg-sky-500/10 dark:ring-sky-500/20">
                            <i class="fa-solid fa-users absolute -bottom-3 -right-2 text-7xl text-sky-500/10" aria-hidden="true"></i>
                            <h2 class="text-sm font-medium text-sky-900/70 dark:text-sky-200/70">Utilisateurs</h2>
                            <p class="mt-1 text-5xl font-black tracking-tighter tabular-nums text-sky-950 dark:text-sky-100" data-count="{{ (int) $d['users']['count'] }}">{{ number_format($d['users']['count'], 0, ',', ' ') }}</p>
                            <p class="mt-2 truncate text-xs text-sky-900/70 dark:text-sky-200/70">
                                @if($d['users']['latest'])
                                    Nouveau : <strong class="font-semibold">{{ $d['users']['latest']['name'] }}</strong>, {{ date('H:i', strtotime($d['users']['latest']['created_at'])) }}
                                @else
                                    Aucun nouveau compte en 24 h
                                @endif
                            </p>
                        </article>
                    @endif
                    @if($d['catalog'])
                        <article class="relative overflow-hidden rounded-2xl bg-teal-50 p-5 ring-1 ring-inset ring-teal-200/70 dark:bg-teal-500/10 dark:ring-teal-500/20">
                            <i class="fa-solid fa-boxes-stacked absolute -bottom-3 -right-2 text-7xl text-teal-500/10" aria-hidden="true"></i>
                            <h2 class="text-sm font-medium text-teal-900/70 dark:text-teal-200/70">Produits et services</h2>
                            <p class="mt-1 text-5xl font-black tracking-tighter tabular-nums text-teal-950 dark:text-teal-100" data-count="{{ (int) $d['catalog']['products'] }}">{{ number_format($d['catalog']['products'], 0, ',', ' ') }}</p>
                            <p class="mt-2 text-xs text-teal-900/70 dark:text-teal-200/70">{{ $d['catalog']['categories'] }} catégorie(s), {{ $d['catalog']['brands'] }} marque(s)</p>
                        </article>
                    @endif
                    @if($d['groups'])
                        <article class="relative overflow-hidden rounded-2xl bg-amber-50 p-5 ring-1 ring-inset ring-amber-200/70 dark:bg-amber-500/10 dark:ring-amber-500/20">
                            <i class="fa-solid fa-people-group absolute -bottom-3 -right-2 text-7xl text-amber-500/10" aria-hidden="true"></i>
                            <h2 class="text-sm font-medium text-amber-900/70 dark:text-amber-200/70">Groupes gérés</h2>
                            <p class="mt-1 text-5xl font-black tracking-tighter tabular-nums text-amber-950 dark:text-amber-100" data-count="{{ (int) $d['groups']['count'] }}">{{ number_format($d['groups']['count'], 0, ',', ' ') }}</p>
                            <p class="mt-2 text-xs text-amber-900/70 dark:text-amber-200/70">Propriétaire ou administrateur</p>
                        </article>
                    @endif
                </section>
            @endif

            {{-- ============ 4. VENTES ============ --}}
            @if($d['sales'])
                <section id="dashboard-sales" aria-labelledby="dashboard-sales-title" class="{{ $panel }} min-w-0 p-5 sm:p-6 lg:order-2 lg:col-span-2" data-orders="{{ json_encode($orders) }}">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h2 id="dashboard-sales-title" class="text-xl font-bold tracking-tight text-slate-900 dark:text-white">Ventes de la semaine</h2>
                            <p class="text-sm text-slate-500 dark:text-slate-400">Survolez le graphique, ou utilisez les flèches du clavier, pour le détail</p>
                        </div>
                        <div class="inline-flex rounded-lg bg-slate-100 p-1 text-xs font-semibold dark:bg-slate-800" role="group" aria-label="Type de graphique">
                            <button type="button" data-chart-mode="area" aria-pressed="true" class="rounded-md px-3 py-1.5 text-slate-500 transition dark:text-slate-400"><i class="fa-solid fa-chart-area mr-1" aria-hidden="true"></i>Courbe</button>
                            <button type="button" data-chart-mode="bars" aria-pressed="false" class="rounded-md px-3 py-1.5 text-slate-500 transition dark:text-slate-400"><i class="fa-solid fa-chart-column mr-1" aria-hidden="true"></i>Barres</button>
                        </div>
                    </div>

                    <dl class="mt-5 grid grid-cols-2 gap-px overflow-hidden rounded-xl bg-slate-200 sm:grid-cols-4 dark:bg-slate-800">
                        <div class="bg-white p-3.5 dark:bg-slate-900"><dt class="text-xs text-slate-500 dark:text-slate-400">Total</dt><dd class="mt-0.5 text-xl font-bold tabular-nums text-slate-900 dark:text-white" data-stat="total">–</dd></div>
                        <div class="bg-white p-3.5 dark:bg-slate-900"><dt class="text-xs text-slate-500 dark:text-slate-400">Moyenne par jour</dt><dd class="mt-0.5 text-xl font-bold tabular-nums text-slate-900 dark:text-white" data-stat="avg">–</dd></div>
                        <div class="bg-white p-3.5 dark:bg-slate-900"><dt class="text-xs text-slate-500 dark:text-slate-400">Meilleur jour</dt><dd class="mt-0.5 truncate text-xl font-bold text-slate-900 dark:text-white" data-stat="best">–</dd></div>
                        <div class="bg-white p-3.5 dark:bg-slate-900"><dt class="text-xs text-slate-500 dark:text-slate-400">Aujourd’hui</dt><dd class="mt-0.5 flex items-center gap-2 text-xl font-bold text-slate-900 dark:text-white"><span class="tabular-nums" data-stat="today">–</span><span class="text-xs font-semibold" data-stat="trend"></span></dd></div>
                    </dl>

                    <div class="relative mt-5 text-slate-400 dark:text-slate-500" data-chart="area" style="min-height:260px"></div>

                    @php $revenueDays = array_filter($orders, static fn($day) => !empty($day['revenue'])); @endphp
                    @if($revenueDays !== [])
                        <div class="mt-5 border-t border-slate-100 pt-5 dark:border-slate-800">
                            <h3 class="text-sm font-semibold text-slate-900 dark:text-white">Chiffre d’affaires par jour</h3>
                            <ul class="mt-3 flex flex-wrap gap-2" aria-label="Chiffre d’affaires par jour">
                                @foreach($revenueDays as $day)
                                    <li class="inline-flex items-center gap-2 rounded-lg bg-slate-100 px-3 py-1.5 text-sm dark:bg-slate-800">
                                        <span class="text-slate-500 dark:text-slate-400">{{ $day['label'] }}</span>
                                        <span class="font-semibold text-slate-900 dark:text-white">{{ implode(' · ', $day['revenue']) }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                </section>

                {{-- Suivi des commandes : barre empilée + frise --}}
                <section aria-labelledby="dashboard-orders-title" class="{{ $panel }} min-w-0 p-5 sm:p-6 lg:order-4 lg:col-span-2">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h2 id="dashboard-orders-title" class="text-xl font-bold tracking-tight text-slate-900 dark:text-white">Suivi des commandes</h2>
                            <p class="text-sm text-slate-500 dark:text-slate-400">Où en sont les commandes actives</p>
                        </div>
                        <a href="/dashboard/sales" class="{{ $link }}">Ouvrir les ventes <i class="fa-solid fa-arrow-right ml-1 text-xs" aria-hidden="true"></i></a>
                    </div>

                    <div class="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-4">
                        @foreach($statusSet as $s)
                            @php $cnt = (int) ($d['sales']['status_counts'][$s['key']] ?? 0); @endphp
                            <div class="rounded-xl border border-slate-200 p-3 dark:border-slate-800">
                                <p class="flex items-center gap-1.5 text-xs text-slate-500 dark:text-slate-400"><span class="h-2 w-2 rounded-full {{ $s['bar'] }}" aria-hidden="true"></span>{{ $s['label'] }}</p>
                                <p class="mt-1 text-2xl font-black tracking-tight tabular-nums text-slate-900 dark:text-white">{{ number_format($cnt, 0, ',', ' ') }}</p>
                                <div class="mt-2 h-1 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800" aria-hidden="true">
                                    <span class="block h-full rounded-full {{ $s['bar'] }}" style="width:{{ $statusTotal > 0 ? round($cnt / $statusTotal * 100, 1) : 0 }}%"></span>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    @if($d['sales']['recent_orders'] !== [])
                        <ol class="relative mt-6 space-y-5 border-l-2 border-dashed border-slate-200 pl-6 dark:border-slate-700" aria-label="Dernières commandes">
                            @foreach($d['sales']['recent_orders'] as $order)
                                <li class="relative flex flex-wrap items-center justify-between gap-x-4 gap-y-1">
                                    <span class="absolute -left-[1.95rem] top-1 h-3.5 w-3.5 rounded-full border-[3px] border-white {{ $statusDot[$order['status']] ?? 'bg-slate-400' }} dark:border-slate-900" aria-hidden="true"></span>
                                    <div class="min-w-0">
                                        <p class="truncate text-sm font-semibold text-slate-900 dark:text-white">{{ $order['reference'] }}</p>
                                        <p class="text-xs text-slate-500 dark:text-slate-400">{{ $statusLabels[$order['status']] ?? $order['status'] }} · {{ date('d/m/Y à H:i', strtotime($order['created_at'])) }}</p>
                                    </div>
                                    <span class="rounded-lg bg-slate-900 px-2.5 py-1 text-sm font-bold tabular-nums text-white dark:bg-white dark:text-slate-900">{{ $order['total'] }}</span>
                                </li>
                            @endforeach
                        </ol>
                    @else
                        <p class="mt-5 rounded-lg bg-slate-50 px-4 py-3 text-sm text-slate-500 dark:bg-slate-800/50 dark:text-slate-400">Aucune commande enregistrée.</p>
                    @endif
                </section>
            @endif

            {{-- ============ 5. INVENTAIRE : flux en 3 étapes ============ --}}
            @if($d['inventory'])
                <section aria-labelledby="dashboard-inventory-title" class="{{ $panel }} min-w-0 p-5 sm:p-6 lg:order-6 lg:col-span-3">
                    <h2 id="dashboard-inventory-title" class="text-xl font-bold tracking-tight text-slate-900 dark:text-white">Parcours du stock</h2>
                    <p class="text-sm text-slate-500 dark:text-slate-400">De la dernière réception à l’état actuel</p>

                    <ol class="relative mt-6 grid grid-cols-1 gap-6 md:grid-cols-3 md:gap-4">
                        <span class="absolute left-[1.15rem] top-3 hidden h-[calc(100%-1.5rem)] w-px bg-slate-200 max-md:block dark:bg-slate-700 md:left-5 md:right-5 md:top-[1.15rem] md:h-px md:w-auto" aria-hidden="true"></span>

                        <li class="relative md:pr-4">
                            <span class="relative flex h-9 w-9 items-center justify-center rounded-full bg-teal-600 text-white ring-4 ring-white dark:ring-slate-900" aria-hidden="true"><i class="fa-solid fa-truck-ramp-box text-sm"></i></span>
                            <h3 class="mt-3 text-sm font-semibold text-slate-900 dark:text-white">Dernière réception</h3>
                            @if($d['inventory']['last_receipt'])
                                <p class="mt-1 truncate font-medium text-slate-800 dark:text-slate-100">{{ $d['inventory']['last_receipt']['product_name'] }}</p>
                                <p class="text-xs text-slate-500 dark:text-slate-400">{{ $d['inventory']['last_receipt']['sku'] }}</p>
                                <p class="mt-2 text-xs"><span class="rounded-md bg-teal-50 px-2 py-1 font-semibold text-teal-700 dark:bg-teal-500/10 dark:text-teal-300">Reçu : {{ $d['inventory']['last_receipt']['quantity'] }}</span>
                                    <time class="ml-1 text-slate-500 dark:text-slate-400" datetime="{{ $d['inventory']['last_receipt']['operational_at'] }}">{{ date('d/m à H:i', strtotime($d['inventory']['last_receipt']['operational_at'])) }}</time></p>
                            @else
                                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Aucune réception enregistrée.</p>
                            @endif
                        </li>

                        <li class="relative md:px-4">
                            <span class="relative flex h-9 w-9 items-center justify-center rounded-full bg-sky-500 text-white ring-4 ring-white dark:ring-slate-900" aria-hidden="true"><i class="fa-solid fa-arrows-rotate text-sm"></i></span>
                            <h3 class="mt-3 text-sm font-semibold text-slate-900 dark:text-white">Dernier mouvement <span class="font-normal text-slate-400">· 1 h</span></h3>
                            @if($d['inventory']['last_movement'])
                                <p class="mt-1 truncate font-medium text-slate-800 dark:text-slate-100">{{ $d['inventory']['last_movement']['product_name'] }}</p>
                                <p class="text-xs text-slate-500 dark:text-slate-400">{{ $d['inventory']['last_movement']['sku'] }}</p>
                                <p class="mt-2 text-xs"><span class="rounded-md bg-sky-50 px-2 py-1 font-semibold text-sky-700 dark:bg-sky-500/10 dark:text-sky-300">{{ $d['inventory']['last_movement']['movement_label'] }} : {{ $d['inventory']['last_movement']['quantity'] }}</span>
                                    <time class="ml-1 text-slate-500 dark:text-slate-400" datetime="{{ $d['inventory']['last_movement']['operational_at'] }}">{{ date('d/m à H:i', strtotime($d['inventory']['last_movement']['operational_at'])) }}</time></p>
                            @else
                                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Aucun mouvement dans la dernière heure.</p>
                            @endif
                        </li>

                        <li class="relative md:pl-4">
                            <span class="relative flex h-9 w-9 items-center justify-center rounded-full {{ $hasStockAlert ? 'bg-red-500' : 'bg-emerald-500' }} text-white ring-4 ring-white dark:ring-slate-900" aria-hidden="true"><i class="fa-solid {{ $hasStockAlert ? 'fa-triangle-exclamation' : 'fa-check' }} text-sm"></i></span>
                            <h3 class="mt-3 text-sm font-semibold text-slate-900 dark:text-white">État actuel</h3>
                            @if($hasStockAlert)
                                <p class="mt-1 truncate font-medium text-red-700 dark:text-red-300">{{ $d['inventory']['out_of_stock']['product_name'] }}</p>
                                <p class="text-xs text-slate-500 dark:text-slate-400">Réf. {{ $d['inventory']['out_of_stock']['sku'] }} · en rupture</p>
                            @else
                                <p class="mt-1 text-sm text-emerald-700 dark:text-emerald-300">Aucune rupture sur les articles actifs.</p>
                            @endif
                        </li>
                    </ol>
                </section>
            @endif

        {{-- ============ COLONNE LATÉRALE ============ --}}
        <div class="min-w-0 space-y-6 lg:order-3">
            @if($d['catalog'])
                {{-- Ticket du produit star --}}
                <aside aria-labelledby="dashboard-demand-title" class="rounded-2xl bg-amber-300 p-2 text-slate-900 shadow-lg shadow-amber-500/20">
                    <div class="rounded-xl border-2 border-dashed border-slate-900/30 p-5">
                        <h2 id="dashboard-demand-title" class="flex items-center gap-2 text-sm font-bold"><i class="fa-solid fa-fire" aria-hidden="true"></i>Produit le plus demandé</h2>
                        @if(!$d['catalog']['can_view_demand'])
                            <p class="mt-4 text-sm font-medium text-slate-800"><i class="fa-solid fa-lock mr-1" aria-hidden="true"></i>Statistiques non accessibles avec vos autorisations.</p>
                        @elseif($d['catalog']['most_requested'])
                            <p class="mt-4 text-2xl font-black leading-tight tracking-tight">{{ $d['catalog']['most_requested']['product_name'] }}</p>
                            <p class="mt-5 flex items-baseline gap-2 border-t-2 border-dashed border-slate-900/30 pt-4">
                                <span class="text-5xl font-black tabular-nums tracking-tighter">{{ $d['catalog']['most_requested']['quantity'] }}</span>
                                <span class="text-sm font-semibold">demandé(s)</span>
                            </p>
                        @else
                            <p class="mt-4 text-sm font-medium text-slate-800">Aucune commande disponible pour établir ce classement.</p>
                        @endif
                    </div>
                </aside>

                <aside aria-labelledby="dashboard-catalog-title" class="{{ $panel }} p-5 sm:p-6">
                    <h2 id="dashboard-catalog-title" class="text-lg font-bold tracking-tight text-slate-900 dark:text-white">Catalogue</h2>
                    <p class="text-sm text-slate-500 dark:text-slate-400">Éléments actifs par type</p>
                    <div
                        class="mt-4 flex flex-col items-center gap-5"
                        data-chart="donut"
                        data-items="{{ json_encode([
                            ['label' => 'Produits & services', 'value' => (int) $d['catalog']['products'], 'color' => '#0d9488'],
                            ['label' => 'Catégories', 'value' => (int) $d['catalog']['categories'], 'color' => '#f59e0b'],
                            ['label' => 'Marques', 'value' => (int) $d['catalog']['brands'], 'color' => '#0ea5e9'],
                        ]) }}"
                    ></div>
                </aside>
            @endif
        </div>

            {{-- Sécurité : 3 segments, un par contrôle --}}
            <aside aria-labelledby="dashboard-account-title" class="{{ $panel }} min-w-0 p-5 sm:p-6 lg:order-5">
                <div class="flex items-start justify-between gap-3">
                    <h2 id="dashboard-account-title" class="text-lg font-bold tracking-tight text-slate-900 dark:text-white">Votre compte</h2>
                    <a href="/dashboard/account/profile" class="{{ $link }}">Profil</a>
                </div>

                <p class="mt-3 text-5xl font-black tracking-tighter tabular-nums {{ $secTone }}" role="img" aria-label="Score de sécurité : {{ $secScore }} %">{{ $secScore }}<span class="text-2xl">&nbsp;%</span></p>
                <div class="mt-3 flex gap-1.5" aria-hidden="true">
                    @foreach($secItems as $item)
                        <span class="h-2 flex-1 rounded-full {{ $item['ok'] ? 'bg-emerald-500' : 'bg-slate-200 dark:bg-slate-700' }}"></span>
                    @endforeach
                </div>
                <ul class="mt-4 space-y-1.5 text-sm">
                    @foreach($secItems as $item)
                        <li class="flex items-center gap-2 {{ $item['ok'] ? 'text-emerald-700 dark:text-emerald-300' : 'text-amber-700 dark:text-amber-300' }}">
                            <i class="fa-solid {{ $item['ok'] ? 'fa-circle-check' : 'fa-triangle-exclamation' }}" aria-hidden="true"></i>{{ $item['label'] }}
                        </li>
                    @endforeach
                </ul>

                <dl class="mt-5 divide-y divide-slate-100 border-t border-slate-100 text-sm dark:divide-slate-800 dark:border-slate-800">
                    <div class="flex items-center justify-between gap-3 py-2.5">
                        <dt class="text-slate-500 dark:text-slate-400">Dernière activité</dt>
                        <dd class="text-right font-medium text-slate-900 dark:text-white">
                            @if($account['last_activity'])
                                <time datetime="{{ $account['last_activity'] }}">{{ date('d/m/Y à H:i', strtotime($account['last_activity'])) }}</time>
                            @else
                                Aucune
                            @endif
                        </dd>
                    </div>
                    <div class="flex items-center justify-between gap-3 py-2.5">
                        <dt class="text-slate-500 dark:text-slate-400">Sessions actives</dt>
                        <dd class="font-bold tabular-nums text-slate-900 dark:text-white">{{ number_format($account['active_sessions'], 0, ',', ' ') }}</dd>
                    </div>
                </dl>
            </aside>
    </div>

    {{-- ============ 6. SANTÉ SYSTÈME : terminal (super-admin) ============ --}}
    @if($d['system'])
        <section aria-labelledby="dashboard-system-title" class="overflow-hidden rounded-2xl bg-slate-950 text-slate-200 ring-1 ring-slate-800">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-800 bg-slate-900 px-5 py-3">
                <div class="flex items-center gap-3">
                    <span class="flex gap-1.5" aria-hidden="true"><span class="h-2.5 w-2.5 rounded-full bg-red-400"></span><span class="h-2.5 w-2.5 rounded-full bg-amber-400"></span><span class="h-2.5 w-2.5 rounded-full bg-emerald-400"></span></span>
                    <h2 id="dashboard-system-title" class="text-sm font-semibold text-white">Santé de l’application</h2>
                </div>
                <p class="text-xs text-slate-400">Réservé au super-administrateur · aucun secret affiché · <span class="font-semibold {{ $okChecks === count($checks) ? 'text-emerald-300' : 'text-amber-300' }}">{{ $okChecks }}/{{ count($checks) }} OK</span></p>
            </div>

            <ul class="divide-y divide-slate-800/80 font-mono text-[13px]" aria-label="État des services système">
                @foreach($checks as $check)
                    <li class="grid grid-cols-[auto_1fr] items-baseline gap-x-3 gap-y-0.5 px-5 py-2.5 sm:grid-cols-[auto_11rem_11rem_1fr]">
                        <span class="h-2 w-2 translate-y-px rounded-full {{ $toneDot[$check['tone']] ?? $toneDot['neutral'] }}" aria-hidden="true"></span>
                        <span class="font-semibold text-white">{{ $check['label'] }}</span>
                        <span class="col-start-2 {{ $toneTxt[$check['tone']] ?? $toneTxt['neutral'] }} sm:col-start-auto">{{ $check['status'] }}</span>
                        <span class="col-start-2 text-slate-500 sm:col-start-auto">{{ $check['detail'] }}</span>
                    </li>
                @endforeach
            </ul>

            <div class="flex flex-wrap items-center justify-between gap-2 border-y border-slate-800 bg-slate-900 px-5 py-3">
                <div>
                    <h3 class="text-sm font-semibold text-white">Services installables</h3>
                    <p class="text-xs text-slate-400">Une installation partielle nécessite une réinstallation ; certains services demandent une configuration complémentaire.</p>
                </div>
                <a href="/dashboard/settings/services" class="text-sm font-semibold text-teal-300 underline-offset-4 hover:underline">Gérer les services <i class="fa-solid fa-arrow-right ml-1 text-xs" aria-hidden="true"></i></a>
            </div>

            @if($d['system']['services'] !== [])
                <ul class="divide-y divide-slate-800/80 font-mono text-[13px]" aria-label="État des services installables">
                    @foreach($d['system']['services'] as $service)
                        <li class="grid grid-cols-[auto_1fr] items-baseline gap-x-3 gap-y-0.5 px-5 py-2.5 sm:grid-cols-[auto_11rem_11rem_1fr]">
                            <span class="h-2 w-2 translate-y-px rounded-full {{ $toneDot[$service['tone']] ?? $toneDot['neutral'] }}" aria-hidden="true"></span>
                            <span class="font-semibold text-white">{{ $service['name'] }}</span>
                            <span class="col-start-2 {{ $toneTxt[$service['tone']] ?? $toneTxt['neutral'] }} sm:col-start-auto">{{ $service['status'] }}</span>
                            <span class="col-start-2 text-slate-500 sm:col-start-auto">{{ $service['detail'] }}</span>
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="px-5 py-4 text-sm text-amber-300">État indisponible : la base de données n’est pas déclarée comme configurée.</p>
            @endif
        </section>
    @endif

    @if(!$hasTiles && !$d['sales'] && !$d['inventory'])
        <section class="rounded-2xl border border-dashed border-slate-300 p-12 text-center dark:border-slate-700">
            <i class="fa-regular fa-folder-open text-3xl text-slate-400 dark:text-slate-500" aria-hidden="true"></i>
            <p class="mt-3 text-sm text-slate-600 dark:text-slate-400">Aucun indicateur n’est disponible avec vos autorisations actuelles.</p>
        </section>
    @endif
</main>