@extends('layouts.app')
@section('content')
<?php
$focus = 'focus:outline-none focus-visible:ring-2 focus-visible:ring-[#ff7a1a] focus-visible:ring-offset-2 focus-visible:ring-offset-[#cfe8dc] dark:focus-visible:ring-offset-[#0c1c1a]';
$panel = 'rounded-md bg-white p-6 shadow-[0_6px_0_#10302c] dark:bg-[#143632] dark:shadow-[0_6px_0_#3a5f59] sm:p-8';
$book  = 'flex min-h-72 flex-col justify-between rounded-t-md p-5 transition hover:-translate-y-1 ' . $focus;
$tag   = 'relative inline-flex min-h-9 items-center rounded-md bg-white py-1.5 pl-9 pr-4 text-sm font-bold shadow-[0_3px_0_#10302c] dark:bg-[#cfe8dc] dark:text-[#0c1c1a] dark:shadow-[0_3px_0_#3a5f59] before:absolute before:left-3 before:top-1/2 before:h-2.5 before:w-2.5 before:-translate-y-1/2 before:rounded-full before:bg-[#cfe8dc] before:ring-2 before:ring-[#10302c] dark:before:bg-[#0c1c1a]';
$documentationBase = rtrim((string) ($documentationBase ?? '/documentation'), '/');
?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Anybody:wdth,wght@50..150,100..900&display=swap">

@include('partials.site-nav', ['active' => 'documentation'])

<main class="min-h-screen bg-[#cfe8dc] text-[#10302c] antialiased dark:bg-[#0c1c1a] dark:text-[#cfe8dc] [font-family:Anybody,ui-sans-serif,system-ui,sans-serif]">
<div class="mx-auto max-w-7xl px-4 pb-24 pt-6 sm:px-6 lg:px-8">
    @include('partials.documentation-nav', ['activeDoc' => 'index', 'documentationBase' => $documentationBase])

    @include('partials.documentation-hero', [
        'crumb' => 'Accueil',
        'title' => 'Tout savoir sur l’application',
        'lead'  => 'Retrouvez les informations nécessaires pour installer, utiliser, administrer et faire évoluer l’application.',
        'documentationBase' => $documentationBase,
    ])

    <section class="mt-16" aria-label="Guides disponibles">
        <div class="-mx-4 overflow-x-auto pb-3 [scrollbar-width:thin] sm:mx-0" role="region" tabindex="0" aria-label="Guides, rangée 1">
            <div class="w-max min-w-full border-b-[14px] border-[#10302c] px-4 dark:border-[#3a5f59] sm:px-0">
                <ul class="flex items-end gap-3">
                    <li class="w-64 shrink-0 sm:w-72">
                        <a href="<?= htmlspecialchars($documentationBase . '/application', ENT_QUOTES, 'UTF-8') ?>" class="<?= $book ?> bg-[#ff7a1a] text-[#10302c]">
                            <svg class="h-8 w-8" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6.042A8.967 8.967 0 0 0 6 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 0 1 6 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 0 1 6-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0 0 18 18a8.967 8.967 0 0 0-6 2.292m0-14.25v14.25" /></svg>
                            <span class="mt-6 block">
                                <span class="block break-words text-3xl font-extrabold leading-none [font-stretch:70%]">Guide de l’application</span>
                                <span class="mt-3 block text-sm leading-6">Installation, comptes, groupes, conversations, réglages, maintenance et résolution des problèmes courants.</span>
                                <span class="mt-4 inline-flex items-center gap-2 text-sm font-bold underline underline-offset-4">Consulter le guide
                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" /></svg>
                                </span>
                            </span>
                        </a>
                    </li>
                    <li class="w-64 shrink-0 sm:w-72">
                        <a href="<?= htmlspecialchars($documentationBase . '/developpeur', ENT_QUOTES, 'UTF-8') ?>" class="<?= $book ?> bg-[#10302c] text-[#cfe8dc] dark:bg-[#cfe8dc] dark:text-[#0c1c1a]">
                            <svg class="h-8 w-8" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M17.25 6.75 22.5 12l-5.25 5.25m-10.5 0L1.5 12l5.25-5.25m7.5-3-4.5 16.5" /></svg>
                            <span class="mt-6 block">
                                <span class="block break-words text-3xl font-extrabold leading-none [font-stretch:70%]">Guide du développeur</span>
                                <span class="mt-3 block text-sm leading-6">Architecture du dépôt, cycle d’une requête, emplacement des changements et ajout de migrations.</span>
                                <span class="mt-4 inline-flex items-center gap-2 text-sm font-bold underline underline-offset-4">Consulter le guide
                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" /></svg>
                                </span>
                            </span>
                        </a>
                    </li>
                    <li class="w-64 shrink-0 sm:w-72">
                        <a href="<?= htmlspecialchars($documentationBase . '/statistiques', ENT_QUOTES, 'UTF-8') ?>" class="<?= $book ?> bg-white text-[#10302c] dark:bg-[#143632] dark:text-[#cfe8dc]">
                            <svg class="h-8 w-8" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 0 1 3 19.875v-6.75ZM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V8.625ZM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V4.125Z" /></svg>
                            <span class="mt-6 block">
                                <span class="block break-words text-3xl font-extrabold leading-none [font-stretch:70%]">Statistiques</span>
                                <span class="mt-3 block text-sm leading-6">Déclaration des ressources et widgets, filtres, exports et routes de l’extension Statistiques.</span>
                                <span class="mt-4 inline-flex items-center gap-2 text-sm font-bold underline underline-offset-4">Consulter le guide
                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" /></svg>
                                </span>
                            </span>
                        </a>
                    </li>
                    <li class="w-64 shrink-0 sm:w-72">
                        <a href="<?= htmlspecialchars($documentationBase . '/developpeur', ENT_QUOTES, 'UTF-8') ?>" class="<?= $book ?> bg-[#cfe8dc] text-[#10302c] dark:bg-[#143632] dark:text-[#cfe8dc]">
                            <svg class="h-8 w-8" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6.75 7.5 3 12l3.75 4.5m10.5-9L21 12l-3.75 4.5M14.25 4.5l-4.5 15" /></svg>
                            <span class="mt-6 block">
                                <span class="block break-words text-3xl font-extrabold leading-none [font-stretch:70%]">Services indépendants</span>
                <span class="mt-3 block text-sm leading-6">Catalogue GitHub, clés approuvées, signature des paquets, installation, migrations et activation.</span>
                                <span class="mt-4 inline-flex items-center gap-2 text-sm font-bold underline underline-offset-4">Guide développeur
                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" /></svg>
                                </span>
                            </span>
                        </a>
                    </li>
                </ul>
            </div>
        </div>

        <ul class="mt-8 flex flex-wrap gap-3" aria-label="Thèmes du guide de l’application">
            <li class="<?= $tag ?>">Installation</li>
            <li class="<?= $tag ?>">Comptes et sécurité</li>
            <li class="<?= $tag ?>">Groupes</li>
            <li class="<?= $tag ?>">Maintenance</li>
            <li class="<?= $tag ?>">Dépannage</li>
        </ul>
    </section>

    <aside class="<?= $panel ?> mt-16 flex flex-col gap-5 sm:flex-row sm:items-center">
        <div class="min-w-0 flex-1">
            <h2 class="text-3xl font-extrabold [font-stretch:80%]">Documentation source</h2>
            <p class="mt-2 max-w-2xl text-base leading-7">
                Les guides Markdown correspondants sont conservés dans le dépôt. Les pages ci-dessus sont leur version consultable depuis le navigateur.
            </p>
        </div>
        <div class="rounded-md bg-[#10302c] px-5 py-4 font-mono text-sm font-bold text-[#cfe8dc] dark:bg-[#cfe8dc] dark:text-[#0c1c1a]">
            <span class="opacity-75">dépôt/</span><span class="text-[#ff7a1a] dark:text-[#10302c]">docs/</span>
        </div>
    </aside>
</div>
</main>
@endsection