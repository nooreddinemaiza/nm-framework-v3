@extends('layouts.app')
@section('content')
<?php
$focus   = 'focus:outline-none focus-visible:ring-2 focus-visible:ring-[#ff7a1a] focus-visible:ring-offset-2 focus-visible:ring-offset-[#cfe8dc] dark:focus-visible:ring-offset-[#0c1c1a]';
$focusW  = 'focus:outline-none focus-visible:ring-2 focus-visible:ring-[#ff7a1a] focus-visible:ring-offset-2 focus-visible:ring-offset-white dark:focus-visible:ring-offset-[#143632]';
$article = 'min-w-0 space-y-16 text-base leading-7 [&_:not(pre)>code]:break-words [&_:not(pre)>code]:rounded [&_:not(pre)>code]:bg-[#10302c]/10 [&_:not(pre)>code]:px-1.5 [&_:not(pre)>code]:py-0.5 [&_:not(pre)>code]:font-mono [&_:not(pre)>code]:text-[0.85em] [&_:not(pre)>code]:font-bold dark:[&_:not(pre)>code]:bg-[#cfe8dc]/15';
$h2      = 'group flex flex-wrap items-center gap-2 break-words text-3xl font-extrabold [font-stretch:80%] sm:text-4xl';
$anchor  = 'rounded px-1 opacity-0 transition-opacity focus-visible:opacity-100 group-hover:opacity-100 ' . $focus;
$panelSm = 'rounded-md bg-white p-5 shadow-[0_4px_0_#10302c] dark:bg-[#143632] dark:shadow-[0_4px_0_#3a5f59]';
$noteInfo = 'flex gap-3 rounded-md border-2 border-dashed border-[#10302c] p-4 text-sm leading-6 dark:border-[#3a5f59]';
$tableWrap = 'overflow-hidden rounded-md bg-white shadow-[0_6px_0_#10302c] dark:bg-[#143632] dark:shadow-[0_6px_0_#3a5f59]';
$thead   = 'bg-[#10302c] text-[#cfe8dc] dark:bg-[#cfe8dc] dark:text-[#0c1c1a]';
$tbody   = 'divide-y-2 divide-dashed divide-[#10302c]/25 dark:divide-[#cfe8dc]/25';
$tr      = 'transition-colors hover:bg-[#e4f3eb] dark:hover:bg-[#0c1c1a]';
$codeFig = 'overflow-hidden rounded-md bg-[#10302c] text-[#cfe8dc] shadow-[0_6px_0_#3a5f59] dark:bg-[#143632]';
$book    = 'flex min-h-44 flex-col justify-between rounded-t-md p-4';
$bookDark = 'bg-[#10302c] text-[#cfe8dc] dark:bg-[#cfe8dc] dark:text-[#0c1c1a]';
$bookOrange = 'bg-[#ff7a1a] text-[#10302c]';
$get     = 'mr-2 rounded-md bg-[#10302c] px-2 py-0.5 font-mono text-xs font-bold text-[#cfe8dc] dark:bg-[#cfe8dc] dark:text-[#0c1c1a]';
$post    = 'mr-2 rounded-md bg-[#ff7a1a] px-2 py-0.5 font-mono text-xs font-bold text-[#10302c]';
$tocLink = '-ml-px block border-l-2 border-transparent py-1.5 pl-4 font-bold underline-offset-4 hover:underline ' . $focusW;
$sideLink = 'mt-4 inline-flex min-h-11 items-center gap-2 rounded text-sm font-bold underline underline-offset-4 ' . $focusW;
$documentationBase = rtrim((string) ($documentationBase ?? '/documentation'), '/');
$inlineLink = 'rounded font-bold underline underline-offset-4 ' . $focus;
?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Anybody:wdth,wght@50..150,100..900&display=swap">

@include('partials.site-nav', ['active' => 'documentation'])

<main class="min-h-screen bg-[#cfe8dc] text-[#10302c] antialiased dark:bg-[#0c1c1a] dark:text-[#cfe8dc] [font-family:Anybody,ui-sans-serif,system-ui,sans-serif]">
<div class="mx-auto max-w-7xl px-4 pb-24 pt-6 sm:px-6 lg:px-8">
    @include('partials.documentation-nav', ['activeDoc' => 'statistiques', 'documentationBase' => $documentationBase])

    @include('partials.documentation-hero', [
        'crumb' => 'Statistiques',
        'title' => 'Extension Statistiques',
        'lead'  => 'Déclarez des ressources et des widgets statistiques dans le bootstrap applicatif, puis exposez-les dans le tableau de bord.',
        'documentationBase' => $documentationBase,
    ])

    <div class="mt-16 grid gap-12 lg:grid-cols-[minmax(0,1fr)_15rem]">
        <article class="<?= $article ?>">

            <section id="declaration" class="scroll-mt-24">
                <h2 class="<?= $h2 ?>">Déclaration <a href="#declaration" aria-label="Lien vers cette section" class="<?= $anchor ?>">#</a></h2>
                <p class="mt-4 max-w-3xl">Déclarez les règles d’accès aux données avec <code>Stats::define()</code>, puis inscrivez la ressource et ses widgets dans <code>StatsRegistry</code>. Dans cette application, les définitions sont centralisées dans <code>src/App/Database/StatsBootstrapper.php</code>.</p>
                <figure class="<?= $codeFig ?> mt-6">
                    <figcaption class="flex items-center gap-2 border-b-2 border-dashed border-[#cfe8dc]/25 px-4 py-2.5">
                        <span class="h-2.5 w-2.5 rounded-full bg-[#cfe8dc]/30"></span><span class="h-2.5 w-2.5 rounded-full bg-[#cfe8dc]/30"></span><span class="h-2.5 w-2.5 rounded-full bg-[#cfe8dc]/30"></span>
                        <span class="ml-2 font-mono text-xs font-bold opacity-75">StatsBootstrapper.php</span>
                    </figcaption>
                    <pre class="overflow-x-auto p-5 font-mono text-sm leading-6 [scrollbar-width:thin]" tabindex="0"><code>Stats::define(User::class, static fn (StatsService $stats) =&gt; $stats
    -&gt;dateColumn('created_at')
    -&gt;exclude(['password'])
    -&gt;filterable(['is_active'])
    -&gt;cache(300)
    -&gt;defaultPeriod('last_30_days'));

StatsRegistry::register(
    StatsResource::make('users', User::class)
        -&gt;label('Utilisateur', 'Utilisateurs')
        -&gt;widgets(
            StatsWidget::kpi('total', 'Utilisateurs')-&gt;count(),
            StatsWidget::timeSeries('signups', 'Inscriptions')
                -&gt;count()-&gt;granularity(Granularity::Day),
            StatsWidget::breakdown('by_status', 'Par statut')
                -&gt;count()-&gt;groupBy('is_active'),
        ),
);</code></pre>
                </figure>
            </section>

            <section id="widgets" class="scroll-mt-24">
                <h2 class="<?= $h2 ?>">Types de widgets et filtres <a href="#widgets" aria-label="Lien vers cette section" class="<?= $anchor ?>">#</a></h2>
                <div class="-mx-4 mt-6 overflow-x-auto pb-3 [scrollbar-width:thin] sm:mx-0" role="region" tabindex="0" aria-label="Types de widgets, rangée 1">
                    <div class="w-max min-w-full border-b-[14px] border-[#10302c] px-4 dark:border-[#3a5f59] sm:px-0">
                        <ul class="flex items-end gap-3">
                            <li class="w-52 shrink-0 sm:w-60"><div class="<?= $book ?> <?= $bookDark ?>"><p class="text-sm font-bold">Une valeur agrégée.</p><h3 class="mt-6 break-words text-3xl font-extrabold leading-none [font-stretch:70%]">KPI</h3></div></li>
                            <li class="w-52 shrink-0 sm:w-60"><div class="<?= $book ?> <?= $bookOrange ?>"><p class="text-sm font-bold">Une évolution par granularité.</p><h3 class="mt-6 break-words text-3xl font-extrabold leading-none [font-stretch:70%]">Séries temporelles</h3></div></li>
                            <li class="w-52 shrink-0 sm:w-60"><div class="<?= $book ?> <?= $bookDark ?>"><p class="text-sm font-bold">Un regroupement par colonne.</p><h3 class="mt-6 break-words text-3xl font-extrabold leading-none [font-stretch:70%]">Répartitions</h3></div></li>
                        </ul>
                    </div>
                </div>
                <p class="mt-6 max-w-3xl">Les agrégations prises en charge comprennent <code>count</code>, <code>countDistinct</code>, <code>sum</code>, <code>avg</code>, <code>min</code> et <code>max</code>.</p>
                <p class="mt-3 max-w-3xl">Les filtres dynamiques ne peuvent viser que les colonnes déclarées par <code>filterable()</code> et utilisent les opérateurs <code>eq</code>, <code>in</code>, <code>between</code>, <code>null</code>, <code>not_null</code> et <code>boolean</code>. Les dates de début et de fin sont inclusives, jusqu’à la fin du jour pour la date de fin.</p>
            </section>

            <section id="routes" class="scroll-mt-24">
                <h2 class="<?= $h2 ?>">Routes HTTP <a href="#routes" aria-label="Lien vers cette section" class="<?= $anchor ?>">#</a></h2>
                <p class="mt-4 max-w-3xl">Préfixe administrateur : <code>/dashboard/settings/database/stats</code>.</p>
                <div class="<?= $tableWrap ?> mt-6">
                    <div class="overflow-x-auto [scrollbar-width:thin] <?= $focusW ?>" role="region" tabindex="0" aria-label="Tableau des routes HTTP">
                        <table class="w-full min-w-[32rem] text-left text-sm">
                            <thead class="<?= $thead ?>">
                                <tr><th scope="col" class="px-5 py-3 font-bold">Route</th><th scope="col" class="px-5 py-3 font-bold">Fonction</th></tr>
                            </thead>
                            <tbody class="<?= $tbody ?>">
                                <tr class="<?= $tr ?>"><td class="px-5 py-3.5"><span class="<?= $get ?>">GET</span><code>/meta</code></td><td class="px-5 py-3.5">Liste les ressources accessibles.</td></tr>
                                <tr class="<?= $tr ?>"><td class="px-5 py-3.5"><span class="<?= $get ?>">GET</span><code>/data</code></td><td class="px-5 py-3.5">Retourne les widgets d’une ressource pour une période.</td></tr>
                                <tr class="<?= $tr ?>"><td class="px-5 py-3.5"><span class="<?= $get ?>">GET</span><code>/widget</code></td><td class="px-5 py-3.5">Calcule un widget spécifique.</td></tr>
                                <tr class="<?= $tr ?>"><td class="px-5 py-3.5"><span class="<?= $get ?>">GET</span><code>/export</code></td><td class="px-5 py-3.5">Exporte en CSV, JSON ou PDF.</td></tr>
                                <tr class="<?= $tr ?>"><td class="px-5 py-3.5"><span class="<?= $post ?>">POST</span><code>/refresh</code></td><td class="px-5 py-3.5">Vide le cache (protection CSRF).</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>

            <section id="acces" class="scroll-mt-24">
                <h2 class="<?= $h2 ?>">Accès et performances <a href="#acces" aria-label="Lien vers cette section" class="<?= $anchor ?>">#</a></h2>
                <p class="mt-4 max-w-3xl">Les permissions par défaut suivent le format <code>{slug}.view</code>, <code>{slug}.api</code>, <code>{slug}.export</code> et <code>{slug}.refresh</code>, en plus de <code>admin.panel</code>. Indexez les colonnes de date, de regroupement et de filtrage. Les colonnes exclues ne sont ni filtrables, ni regroupables, ni exportables.</p>
            </section>

            <div role="note" class="<?= $noteInfo ?>">
                <svg class="mt-0.5 h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m11.25 11.25.041-.02a.75.75 0 0 1 1.063.852l-.708 2.836a.75.75 0 0 0 1.063.853l.041-.021M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9-3.75h.008v.008H12V8.25Z" /></svg>
                <p class="min-w-0"><span class="sr-only">Information : </span>Le guide complet de référence reste disponible dans <code>docs/stats.md</code>. Retrouvez aussi le <a class="<?= $inlineLink ?>" href="<?= htmlspecialchars($documentationBase . '/developpeur', ENT_QUOTES, 'UTF-8') ?>">guide du développeur</a>.</p>
            </div>
        </article>

        <aside class="order-first lg:order-last lg:sticky lg:top-24 lg:self-start">
            <nav class="<?= $panelSm ?>" aria-label="Sur cette page">
                <p class="text-xl font-extrabold [font-stretch:80%]">Sur cette page</p>
                <ul class="mt-4 space-y-0.5 border-l border-[#10302c]/25 text-sm dark:border-[#cfe8dc]/25">
                    <li><a data-toc href="#declaration" class="<?= $tocLink ?>">Déclaration</a></li>
                    <li><a data-toc href="#widgets" class="<?= $tocLink ?>">Widgets et filtres</a></li>
                    <li><a data-toc href="#routes" class="<?= $tocLink ?>">Routes HTTP</a></li>
                    <li><a data-toc href="#acces" class="<?= $tocLink ?>">Accès et performances</a></li>
                </ul>
                <a href="<?= htmlspecialchars($documentationBase . '/developpeur', ENT_QUOTES, 'UTF-8') ?>" class="<?= $sideLink ?>">Guide développeur <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" /></svg></a>
            </nav>
        </aside>
    </div>
</div>
</main>
@include('partials.documentation-scrollspy')
@endsection