@extends('layouts.app')
@title(($appName ?? 'NM Base Framework') . ' · Framework PHP')
@push('head')
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;500;600;700&family=IBM+Plex+Sans:wght@400;500;600;700&display=swap">
<script src="/assets/js/nm-welcome.js" defer></script>
@endpush
@section('content')
<?php
$newsletterHomeSection = '';
if (app()->has(\Core\Services\Registry\IndependentServiceManager::class)
    && app()->get(\Core\Services\Registry\IndependentServiceManager::class)->isEnabled('newsletter')) {
    $newsletterHomeSection = app()->get(\NM\Services\Newsletter\Services\NewsletterPublicSection::class)->render('home');
}
?>
<main id="top" class="min-h-screen overflow-hidden bg-[#f7f9fc] font-[IBM_Plex_Sans,ui-sans-serif,sans-serif] text-slate-900 selection:bg-cyan-300/30 dark:bg-[#10141a] dark:text-[#e8edf2]">
    <header class="sticky top-0 z-30 border-b border-slate-200 bg-white/90 backdrop-blur-xl dark:border-white/10 dark:bg-[#10141a]/90">
        <div class="mx-auto flex min-h-[76px] max-w-7xl items-center justify-between gap-5 px-5 sm:px-8">
            <a class="group flex shrink-0 items-center gap-3" href="/" aria-label="NM Base Framework, accueil">
                <span class="block h-11 w-[72px] shrink-0">
                    <img src="/assets/image/logo.png" alt="Logo NM Base Framework" class="h-full w-full object-contain dark:hidden">
                    <img src="/assets/image/logo-light.png" alt="" aria-hidden="true" class="hidden h-full w-full object-contain dark:block">
                </span>
                <span class="hidden sm:block">
                    <span class="block font-mono text-[11px] font-semibold tracking-[0.16em] text-slate-900 dark:text-white">NM BASE</span>
                    <span class="mt-1 block font-mono text-[9px] tracking-[0.18em] text-slate-500">FRAMEWORK <span class="text-cyan-600 dark:text-cyan-400">/ 3.0.1</span></span>
                </span>
            </a>

            <nav class="hidden items-center gap-8 text-sm text-slate-600 dark:text-slate-400 md:flex" aria-label="Navigation principale">
                <a class="transition-colors hover:text-cyan-700 dark:hover:text-cyan-300" href="#services">Fonctionnalités</a>
                <a class="transition-colors hover:text-cyan-700 dark:hover:text-cyan-300" href="#about">À propos</a>
                @if($appInstalled ?? false)
                <a class="transition-colors hover:text-cyan-700 dark:hover:text-cyan-300" href="#access">Accès</a>
                @else
                <a class="transition-colors hover:text-cyan-700 dark:hover:text-cyan-300" href="#installation">Installation</a>
                @endif
            </nav>

            <div class="flex shrink-0 items-center gap-1 sm:gap-3">
                @include('layouts.theme-toggle')
            @if($appInstalled ?? false)
            <a class="inline-flex min-h-10 items-center gap-2 rounded-md border border-cyan-600/30 px-3 text-xs font-semibold text-cyan-700 transition hover:border-cyan-500 hover:bg-cyan-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-500 dark:border-cyan-400/40 dark:text-cyan-200 dark:hover:border-cyan-300 dark:hover:bg-cyan-300/10 sm:px-4" href="/connexion/">
                <span class="sm:hidden">Espace</span><span class="hidden sm:inline">Accéder à mon espace</span> <span aria-hidden="true">↗</span>
            </a>
            @else
            <a class="inline-flex min-h-10 items-center gap-2 rounded-md border border-cyan-600/30 px-3 text-xs font-semibold text-cyan-700 transition hover:border-cyan-500 hover:bg-cyan-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-500 dark:border-cyan-400/40 dark:text-cyan-200 dark:hover:border-cyan-300 dark:hover:bg-cyan-300/10 sm:px-4" href="#installation">
                Démarrer <span aria-hidden="true">↗</span>
            </a>
            @endif
            </div>
        </div>
    </header>

    <section class="relative isolate border-b border-slate-200 dark:border-white/10" aria-labelledby="hero-title">
        <div class="pointer-events-none absolute -right-32 top-12 -z-10 h-96 w-96 rounded-full bg-cyan-500/10 blur-3xl"></div>
        <div class="mx-auto grid max-w-7xl items-center gap-14 px-5 py-20 sm:px-8 sm:py-28 lg:grid-cols-[1.05fr_0.95fr] lg:gap-16 lg:py-32">
            <div>
                <p class="mb-7 inline-flex items-center gap-3 rounded-full border border-slate-200 bg-white/80 px-4 py-2 font-mono text-[10px] font-medium uppercase tracking-[0.16em] text-slate-600 dark:border-white/10 dark:bg-white/[0.03] dark:text-slate-300">
                    <span class="relative flex h-2 w-2" aria-hidden="true">
                        <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-cyan-400 opacity-50"></span>
                        <span class="relative inline-flex h-2 w-2 rounded-full bg-cyan-400"></span>
                    </span>
                    Framework PHP orienté objet
                </p>
                <h1 id="hero-title" class="max-w-3xl text-5xl font-semibold leading-[1.04] tracking-[-0.055em] text-slate-950 dark:text-white sm:text-6xl lg:text-7xl">
                    Un socle solide.<br>
                    <span class="text-cyan-700 dark:text-cyan-300">Des idées libres.</span>
                </h1>
                <p class="mt-7 max-w-xl text-base leading-7 text-slate-600 dark:text-slate-400 sm:text-lg sm:leading-8">
                    NM Base Framework réunit les outils essentiels pour construire des applications claires, fiables et prêtes à grandir — sans vous imposer une architecture opaque.
                </p>

                <div class="mt-9 flex flex-wrap items-center gap-4">
                    @if($appInstalled ?? false)
                    <a class="inline-flex min-h-12 items-center gap-3 rounded-md bg-cyan-300 px-5 text-sm font-semibold text-[#10141a] transition hover:-translate-y-0.5 hover:bg-cyan-200 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-200 focus-visible:ring-offset-2 focus-visible:ring-offset-[#10141a]" href="/connexion/">
                        Accéder à mon espace <span aria-hidden="true">↗</span>
                    </a>
                    <a class="inline-flex min-h-12 items-center gap-2 px-2 text-sm text-slate-700 transition hover:text-slate-950 dark:text-slate-300 dark:hover:text-white" href="#services">Explorer le framework <span aria-hidden="true">↓</span></a>
                    @else
                    <a class="inline-flex min-h-12 items-center gap-3 rounded-md bg-cyan-300 px-5 text-sm font-semibold text-[#10141a] transition hover:-translate-y-0.5 hover:bg-cyan-200 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-200 focus-visible:ring-offset-2 focus-visible:ring-offset-[#10141a]" href="#installation">
                        Lancer l’installation <span aria-hidden="true">↗</span>
                    </a>
                    <a class="inline-flex min-h-12 items-center gap-2 px-2 text-sm text-slate-700 transition hover:text-slate-950 dark:text-slate-300 dark:hover:text-white" href="#services">Explorer les fonctionnalités <span aria-hidden="true">↓</span></a>
                    @endif
                </div>

                <div class="mt-11 flex flex-wrap gap-x-6 gap-y-3 border-t border-slate-200 pt-5 font-mono text-[10px] uppercase tracking-[0.13em] text-slate-500 dark:border-white/10">
                    <span>PHP 8.1+</span>
                    <span>Architecture PSR-4</span>
                    <span>MySQL · PostgreSQL · SQLite</span>
                </div>
            </div>

            <div class="relative mx-auto w-full max-w-xl">
                <div class="absolute -inset-4 rounded-2xl border border-cyan-400/10"></div>
                <div class="relative overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xl dark:border-white/10 dark:bg-[#151b22] dark:shadow-[0_28px_90px_rgba(0,0,0,0.35)]">
                    <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4 dark:border-white/10">
                        <div class="flex items-center gap-2.5">
                            <span class="h-2.5 w-2.5 rounded-full bg-[#ff6b5f]"></span>
                            <span class="h-2.5 w-2.5 rounded-full bg-[#e6b450]"></span>
                            <span class="h-2.5 w-2.5 rounded-full bg-[#4fc28a]"></span>
                            <span class="ml-3 font-mono text-[11px] text-slate-600 dark:text-slate-400">nm@framework: ~/app</span>
                        </div>
                        @if($appInstalled ?? false)
                        <span class="rounded border border-emerald-600/25 bg-emerald-50 px-2 py-1 font-mono text-[9px] font-semibold tracking-widest text-emerald-700 dark:border-emerald-400/25 dark:bg-emerald-400/10 dark:text-emerald-300">RUNNING</span>
                        @else
                        <span class="rounded border border-cyan-600/25 bg-cyan-50 px-2 py-1 font-mono text-[9px] font-semibold tracking-widest text-cyan-700 dark:border-cyan-400/25 dark:bg-cyan-400/10 dark:text-cyan-300">READY</span>
                        @endif
                    </div>

                    <div class="min-h-[270px] space-y-4 px-6 py-7 font-mono text-xs leading-6 sm:px-8 sm:py-8 sm:text-[13px]">
                        @if($appInstalled ?? false)
                        <p class="text-slate-500"># votre plateforme est prête</p>
                        <p><span class="text-cyan-700 dark:text-cyan-300">›</span> NM Base Framework</p>
                        <p class="text-emerald-700 dark:text-emerald-300">Installation terminée.</p>
                        <p class="pt-3 text-slate-500"># accéder à votre espace</p>
                        <p><span class="text-cyan-700 dark:text-cyan-300">›</span> <span class="text-slate-900 dark:text-white">/connexion/</span></p>
                        <p class="text-slate-600 dark:text-slate-400">Authentification sécurisée · Accès selon permissions</p>
                        @else
                        <p class="text-slate-500"># initialiser votre environnement</p>
                        <p><span class="text-cyan-700 dark:text-cyan-300">$</span> php bin/console install:init</p>
                        <p class="text-emerald-700 dark:text-emerald-300">Installation initialisée.</p>
                        <p class="pt-3 text-slate-500"># ouvrir l’assistant web</p>
                        <p><span class="text-cyan-700 dark:text-cyan-300">$</span> php bin/console install:web</p>
                        <p class="text-slate-600 dark:text-slate-400">URL prête <span class="text-cyan-700 dark:text-cyan-300">·</span> HTTP local ou HTTPS</p>
                        @endif
                    </div>

                    <div class="flex items-center justify-between border-t border-slate-200 px-6 py-4 font-mono text-[10px] text-slate-500 dark:border-white/10 sm:px-8">
                        <span class="inline-flex items-center gap-2">
                            <span class="h-1.5 w-1.5 rounded-full bg-emerald-400"></span>
                            @if($appInstalled ?? false)
                            plateforme opérationnelle
                            @else
                            noyau opérationnel
                            @endif
                        </span>
                        <span>v3.0.1</span>
                    </div>
                </div>
                <p class="mt-5 text-center font-mono text-[10px] uppercase tracking-[0.18em] text-slate-500 dark:text-slate-600">Conçu pour le terrain, prêt pour la suite</p>
            </div>
        </div>
    </section>

    <section id="services" class="border-b border-slate-200 bg-slate-100 py-20 dark:border-white/10 dark:bg-[#131920] sm:py-24" aria-labelledby="services-title">
        <div class="mx-auto max-w-7xl px-5 sm:px-8">
            <div class="mb-12 flex flex-col justify-between gap-6 sm:mb-14 md:flex-row md:items-end">
                <div>
                    <p class="mb-4 font-mono text-[10px] font-semibold uppercase tracking-[0.2em] text-cyan-700 dark:text-cyan-300">01 / Les briques</p>
                    <h2 id="services-title" class="text-4xl font-semibold tracking-[-0.045em] text-slate-950 dark:text-white sm:text-5xl">Tout ce qu’il faut.<br><span class="text-slate-500">Rien d’imposé.</span></h2>
                </div>
                <p class="max-w-md text-sm leading-6 text-slate-600 dark:text-slate-400">Des composants indépendants, assemblés dans une architecture conçue pour rester lisible, testable et extensible.</p>
            </div>

            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3" role="list" aria-label="Fonctionnalités du framework">
                <article class="group min-h-52 rounded-lg border border-slate-200 bg-white p-6 transition-all duration-300 hover:border-cyan-500/50 dark:border-white/10 dark:bg-[#171e26] dark:hover:border-cyan-300/40" data-service-card data-service-index="0" role="listitem">
                    <div class="mb-8 flex items-center justify-between"><span class="text-xl text-cyan-700 dark:text-cyan-300" data-service-icon aria-hidden="true">↗</span><span class="font-mono text-[10px] text-slate-500 dark:text-slate-600" data-service-number>01</span></div>
                    <p class="mb-2 font-mono text-[9px] font-semibold tracking-[0.18em] text-cyan-700/90 dark:text-cyan-300/80" data-service-label>ROUTING</p>
                    <h3 class="mb-2 text-base font-semibold text-slate-900 dark:text-white" data-service-title>Routes & middleware</h3>
                    <p class="text-sm leading-6 text-slate-600 dark:text-slate-400" data-service-description>Un routage expressif avec groupes, contrôleurs, middleware et cache.</p>
                </article>
                <article class="group min-h-52 rounded-lg border border-slate-200 bg-white p-6 transition-all duration-300 hover:border-cyan-500/50 dark:border-white/10 dark:bg-[#171e26] dark:hover:border-cyan-300/40" data-service-card data-service-index="1" role="listitem">
                    <div class="mb-8 flex items-center justify-between"><span class="text-xl text-cyan-700 dark:text-cyan-300" data-service-icon aria-hidden="true">⌘</span><span class="font-mono text-[10px] text-slate-500 dark:text-slate-600" data-service-number>02</span></div>
                    <p class="mb-2 font-mono text-[9px] font-semibold tracking-[0.18em] text-cyan-700/90 dark:text-cyan-300/80" data-service-label>CONTAINER</p>
                    <h3 class="mb-2 text-base font-semibold text-slate-900 dark:text-white" data-service-title>Injection de dépendances</h3>
                    <p class="text-sm leading-6 text-slate-600 dark:text-slate-400" data-service-description>Un conteneur clair et des service providers pour composer l’application.</p>
                </article>
                <article class="group min-h-52 rounded-lg border border-slate-200 bg-white p-6 transition-all duration-300 hover:border-cyan-500/50 dark:border-white/10 dark:bg-[#171e26] dark:hover:border-cyan-300/40" data-service-card data-service-index="2" role="listitem">
                    <div class="mb-8 flex items-center justify-between"><span class="text-xl text-cyan-700 dark:text-cyan-300" data-service-icon aria-hidden="true">▤</span><span class="font-mono text-[10px] text-slate-500 dark:text-slate-600" data-service-number>03</span></div>
                    <p class="mb-2 font-mono text-[9px] font-semibold tracking-[0.18em] text-cyan-700/90 dark:text-cyan-300/80" data-service-label>DATABASE</p>
                    <h3 class="mb-2 text-base font-semibold text-slate-900 dark:text-white" data-service-title>Base de données</h3>
                    <p class="text-sm leading-6 text-slate-600 dark:text-slate-400" data-service-description>Query builder, migrations et support MySQL, PostgreSQL et SQLite.</p>
                </article>
                <article class="group min-h-52 rounded-lg border border-slate-200 bg-white p-6 transition-all duration-300 hover:border-cyan-500/50 dark:border-white/10 dark:bg-[#171e26] dark:hover:border-cyan-300/40" data-service-card data-service-index="3" role="listitem">
                    <div class="mb-8 flex items-center justify-between"><span class="text-xl text-cyan-700 dark:text-cyan-300" data-service-icon aria-hidden="true">◈</span><span class="font-mono text-[10px] text-slate-500 dark:text-slate-600" data-service-number>04</span></div>
                    <p class="mb-2 font-mono text-[9px] font-semibold tracking-[0.18em] text-cyan-700/90 dark:text-cyan-300/80" data-service-label>SECURITY</p>
                    <h3 class="mb-2 text-base font-semibold text-slate-900 dark:text-white" data-service-title>Auth & autorisations</h3>
                    <p class="text-sm leading-6 text-slate-600 dark:text-slate-400" data-service-description>Sessions, tokens, JWT, 2FA, gates et policies pour sécuriser les accès.</p>
                </article>
                <article class="group min-h-52 rounded-lg border border-slate-200 bg-white p-6 transition-all duration-300 hover:border-cyan-500/50 dark:border-white/10 dark:bg-[#171e26] dark:hover:border-cyan-300/40" data-service-card data-service-index="4" role="listitem">
                    <div class="mb-8 flex items-center justify-between"><span class="text-xl text-cyan-700 dark:text-cyan-300" data-service-icon aria-hidden="true">▧</span><span class="font-mono text-[10px] text-slate-500 dark:text-slate-600" data-service-number>05</span></div>
                    <p class="mb-2 font-mono text-[9px] font-semibold tracking-[0.18em] text-cyan-700/90 dark:text-cyan-300/80" data-service-label>VIEW ENGINE</p>
                    <h3 class="mb-2 text-base font-semibold text-slate-900 dark:text-white" data-service-title>Vues composables</h3>
                    <p class="text-sm leading-6 text-slate-600 dark:text-slate-400" data-service-description>Layouts, composants, partials, assets et cache de templates.</p>
                </article>
                <article class="group min-h-52 rounded-lg border border-slate-200 bg-white p-6 transition-all duration-300 hover:border-cyan-500/50 dark:border-white/10 dark:bg-[#171e26] dark:hover:border-cyan-300/40" data-service-card data-service-index="5" role="listitem">
                    <div class="mb-8 flex items-center justify-between"><span class="text-xl text-cyan-700 dark:text-cyan-300" data-service-icon aria-hidden="true">⌁</span><span class="font-mono text-[10px] text-slate-500 dark:text-slate-600" data-service-number>06</span></div>
                    <p class="mb-2 font-mono text-[9px] font-semibold tracking-[0.18em] text-cyan-700/90 dark:text-cyan-300/80" data-service-label>SERVICE REGISTRY</p>
                    <h3 class="mb-2 text-base font-semibold text-slate-900 dark:text-white" data-service-title>Services indépendants</h3>
                    <p class="text-sm leading-6 text-slate-600 dark:text-slate-400" data-service-description>Découverte et gestion de modules installables, sans dépendance Composer.</p>
                </article>
            </div>
            <p class="mt-6 inline-flex items-center gap-2 font-mono text-[10px] text-slate-600 dark:text-slate-500"><span class="h-1.5 w-1.5 rounded-full bg-cyan-500 dark:bg-cyan-400"></span> Le catalogue évolue — laissez les modules défiler.</p>
        </div>
    </section>

    <section id="about" class="border-b border-slate-200 py-20 dark:border-white/10 sm:py-24" aria-labelledby="about-title">
        <div class="mx-auto grid max-w-7xl items-center gap-12 px-5 sm:px-8 lg:grid-cols-[1fr_0.8fr] lg:gap-20">
            <div>
                <p class="mb-4 font-mono text-[10px] font-semibold uppercase tracking-[0.2em] text-cyan-700 dark:text-cyan-300">02 / À propos</p>
                <h2 id="about-title" class="text-4xl font-semibold leading-tight tracking-[-0.045em] text-slate-950 dark:text-white sm:text-5xl">Une approche terrain.<br><span class="text-slate-500">Du système au code.</span></h2>
                <p class="mt-7 max-w-2xl text-sm leading-7 text-slate-600 dark:text-slate-400 sm:text-base">
                    Je suis <strong class="font-semibold text-slate-200">Nour-eddine Maiza</strong>, administrateur systèmes & réseaux et développeur PHP. J’ai créé NM Base Framework pour bâtir des applications utiles au terrain : interfaces d’administration, outils de supervision et plateformes métier.
                </p>
                <p class="mt-4 max-w-2xl text-sm leading-7 text-slate-600 dark:text-slate-400 sm:text-base">
                    Une approche orientée objet, un routage interne et des composants explicites : le framework accompagne vos choix, il ne les remplace pas.
                </p>
                <div class="mt-8 flex flex-wrap gap-3">
                    <a class="inline-flex items-center gap-2 rounded-md border border-slate-300 px-4 py-2.5 text-xs font-medium text-slate-700 transition hover:border-cyan-500 hover:text-cyan-700 dark:border-white/10 dark:text-slate-300 dark:hover:border-cyan-300/50 dark:hover:text-cyan-200" href="https://nooreddinemaiza.github.io/" target="_blank" rel="noopener noreferrer">Portfolio <span aria-hidden="true">↗</span></a>
                    <a class="inline-flex items-center gap-2 rounded-md border border-slate-300 px-4 py-2.5 text-xs font-medium text-slate-700 transition hover:border-cyan-500 hover:text-cyan-700 dark:border-white/10 dark:text-slate-300 dark:hover:border-cyan-300/50 dark:hover:text-cyan-200" href="https://linkedin.com/in/nooreddinemaiza" target="_blank" rel="noopener noreferrer">LinkedIn <span aria-hidden="true">↗</span></a>
                    <a class="inline-flex items-center gap-2 rounded-md border border-slate-300 px-4 py-2.5 text-xs font-medium text-slate-700 transition hover:border-cyan-500 hover:text-cyan-700 dark:border-white/10 dark:text-slate-300 dark:hover:border-cyan-300/50 dark:hover:text-cyan-200" href="mailto:nooreddine.maiza@gmail.com">Email <span aria-hidden="true">↗</span></a>
                </div>
            </div>
            <figure class="relative mx-auto w-full max-w-sm">
                <div class="absolute -inset-3 rounded-xl border border-cyan-300/20"></div>
                <div class="relative overflow-hidden rounded-lg border border-slate-200 bg-white dark:border-white/10 dark:bg-[#171e26]">
                    <img src="/assets/image/nooreddine-maiza.png" alt="Portrait de Nour-eddine Maiza" width="460" height="460" loading="lazy" decoding="async" class="aspect-square w-full object-cover grayscale-[20%]">
                    <figcaption class="flex items-center justify-between border-t border-slate-200 px-5 py-4 font-mono text-[10px] text-slate-600 dark:border-white/10 dark:text-slate-400">
                        <span>Salé, Maroc</span><span class="text-cyan-700 dark:text-cyan-300">SYSADMIN · PHP</span>
                    </figcaption>
                </div>
            </figure>
        </div>
    </section>

    @if($appInstalled ?? false)
    <section id="access" class="bg-slate-100 py-20 dark:bg-[#131920] sm:py-24" aria-labelledby="access-title">
        <div class="mx-auto grid max-w-7xl gap-10 px-5 sm:px-8 md:grid-cols-[1fr_auto] md:items-center">
            <div>
                <p class="mb-4 font-mono text-[10px] font-semibold uppercase tracking-[0.2em] text-emerald-700 dark:text-emerald-300">03 / Installation terminée</p>
                <h2 id="access-title" class="text-4xl font-semibold tracking-[-0.045em] text-slate-950 dark:text-white sm:text-5xl">Votre plateforme est prête.</h2>
                <p class="mt-5 max-w-2xl text-sm leading-7 text-slate-600 dark:text-slate-400">Connectez-vous pour accéder aux espaces et outils autorisés pour votre compte.</p>
            </div>
            <a class="inline-flex min-h-12 items-center justify-center gap-3 rounded-md bg-cyan-300 px-6 text-sm font-semibold text-[#10141a] transition hover:-translate-y-0.5 hover:bg-cyan-200 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-200 focus-visible:ring-offset-2 focus-visible:ring-offset-slate-100 dark:focus-visible:ring-offset-[#131920]" href="/connexion/">Se connecter <span aria-hidden="true">↗</span></a>
        </div>
    </section>
    @else
    <section id="installation" class="bg-slate-100 py-20 dark:bg-[#131920] sm:py-24" aria-labelledby="install-title">
        <div class="mx-auto max-w-7xl px-5 sm:px-8">
            <div class="mb-12 max-w-2xl">
                <p class="mb-4 font-mono text-[10px] font-semibold uppercase tracking-[0.2em] text-cyan-700 dark:text-cyan-300">03 / Premier lancement</p>
                <h2 id="install-title" class="text-4xl font-semibold tracking-[-0.045em] text-slate-950 dark:text-white sm:text-5xl">Trois étapes.<br><span class="text-slate-500">Votre environnement.</span></h2>
                <p class="mt-5 text-sm leading-7 text-slate-600 dark:text-slate-400">L’initialisation se fait depuis le terminal du serveur. Gardez les identifiants générés à portée de main.</p>
            </div>
            <div class="grid gap-3 md:grid-cols-3">
                <article class="rounded-lg border border-slate-200 bg-white p-6 dark:border-white/10 dark:bg-[#171e26]">
                    <span class="font-mono text-xs text-cyan-700 dark:text-cyan-300">01</span>
                    <h3 class="mt-5 text-base font-semibold text-slate-900 dark:text-white">Initialiser</h3>
                    <p class="mt-2 text-sm leading-6 text-slate-600 dark:text-slate-400">Depuis la racine du projet sur le serveur :</p>
                    <code class="mt-5 block overflow-x-auto rounded bg-slate-100 px-3 py-2.5 font-mono text-[11px] text-cyan-800 dark:bg-[#0e1217] dark:text-cyan-200">php bin/console install:init</code>
                </article>
                <article class="rounded-lg border border-slate-200 bg-white p-6 dark:border-white/10 dark:bg-[#171e26]">
                    <span class="font-mono text-xs text-cyan-700 dark:text-cyan-300">02</span>
                    <h3 class="mt-5 text-base font-semibold text-slate-900 dark:text-white">Ouvrir l’assistant</h3>
                    <p class="mt-2 text-sm leading-6 text-slate-600 dark:text-slate-400">La commande affiche l’URL de reprise sécurisée :</p>
                    <code class="mt-5 block overflow-x-auto rounded bg-slate-100 px-3 py-2.5 font-mono text-[11px] text-cyan-800 dark:bg-[#0e1217] dark:text-cyan-200">php bin/console install:web</code>
                </article>
                <article class="rounded-lg border border-slate-200 bg-white p-6 dark:border-white/10 dark:bg-[#171e26]">
                    <span class="font-mono text-xs text-cyan-700 dark:text-cyan-300">03</span>
                    <h3 class="mt-5 text-base font-semibold text-slate-900 dark:text-white">Configurer</h3>
                    <p class="mt-2 text-sm leading-6 text-slate-600 dark:text-slate-400">Suivez les étapes web, puis reprenez migrations et seeders en CLI si demandé.</p>
                    <code class="mt-5 block overflow-x-auto rounded bg-slate-100 px-3 py-2.5 font-mono text-[11px] text-cyan-800 dark:bg-[#0e1217] dark:text-cyan-200">php bin/console install:continue</code>
                </article>
            </div>
            <div class="mt-8 flex flex-wrap items-center gap-4">
                <a class="inline-flex min-h-12 items-center gap-3 rounded-md bg-cyan-300 px-5 text-sm font-semibold text-[#10141a] transition hover:-translate-y-0.5 hover:bg-cyan-200" href="/?stat=install">Accéder à l’assistant <span aria-hidden="true">↗</span></a>
                <a class="inline-flex min-h-12 items-center gap-2 rounded-md border border-slate-300 px-5 text-sm font-medium text-slate-700 transition hover:border-cyan-500 hover:text-cyan-700 dark:border-white/15 dark:text-slate-300 dark:hover:border-cyan-300/50 dark:hover:text-cyan-200" href="/documentation/installation">Lire le guide d’installation <span aria-hidden="true">→</span></a>
                <p class="w-full font-mono text-[10px] text-slate-600 dark:text-slate-500">À exécuter après <code class="text-slate-700 dark:text-slate-300">install:init</code> sur le serveur.</p>
            </div>
        </div>
    </section>
    @endif

    <footer class="border-t border-slate-200 bg-white dark:border-white/10 dark:bg-[#0c1015]">
        <div class="mx-auto flex max-w-7xl flex-col gap-5 px-5 py-7 sm:px-8 md:flex-row md:items-center md:justify-between">
            <a class="flex items-center gap-3" href="/" aria-label="NM Base Framework, accueil">
                <span class="block h-9 w-[60px] shrink-0">
                    <img src="/assets/image/logo.png" alt="" aria-hidden="true" class="h-full w-full object-contain dark:hidden">
                    <img src="/assets/image/logo-light.png" alt="" aria-hidden="true" class="hidden h-full w-full object-contain dark:block">
                </span>
                <span class="font-mono text-[10px] font-semibold tracking-[0.14em] text-slate-700 dark:text-slate-300">NM BASE FRAMEWORK <span class="text-slate-500 dark:text-slate-600">· 3.0.1</span></span>
            </a>
            <p class="text-xs text-slate-600 dark:text-slate-500">Un framework maison, conçu pour bâtir des applications qui comptent.</p>
            <a class="text-xs text-slate-600 transition hover:text-cyan-700 dark:text-slate-400 dark:hover:text-cyan-300" href="#top">Retour en haut ↑</a>
        </div>
    </footer>
</main>
    <?= $newsletterHomeSection ?>
@endsection
