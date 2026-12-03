@extends('layouts.app')
@push('head')
<link rel="stylesheet" href="/assets/css/nm-welcome.css">
@endpush
@section('content')
<div class="nm-home nm-install-doc" id="top">
    <header class="nm-header">
        <div class="nm-shell nm-header__inner">
            <a class="nm-brand" href="/" aria-label="NM Base Framework, accueil">
                <span class="nm-brand__mark" aria-hidden="true">NM</span>
                <span class="nm-brand__name">NM BASE FRAMEWORK</span>
                <span class="nm-version">V.3.0.1</span>
            </a>
            <a class="nm-header__cta" href="/">Retour à l'accueil <span aria-hidden="true">↗</span></a>
        </div>
    </header>

    <section class="nm-guide">
        <div class="nm-shell">
            <nav class="nm-guide__crumbs" aria-label="Fil d’Ariane">
                <a href="/">Accueil</a><span aria-hidden="true">/</span><span aria-current="page">Installation</span>
            </nav>
            <header class="nm-guide__header">
                <p class="nm-eyebrow">Guide de démarrage sécurisé</p>
                <h1>Installer le framework.<br><em>Pas à pas.</em></h1>
                <p>L'amorçage se fait depuis le terminal du serveur. L'assistant web prend ensuite le relais pour les réglages de l'application.</p>
            </header>

            <ol class="nm-guide__steps">
                <li class="nm-guide-step">
                    <span class="nm-guide-step__number">01</span>
                    <div>
                        <p class="nm-guide-step__label">Sur le serveur</p>
                        <h2>Initialisez l'installation</h2>
                        <p>Depuis la racine du projet, lancez la commande. Elle crée l'identité console et active la maintenance pendant la configuration.</p>
                        <pre><code>php bin/console install:init</code></pre>
                        <p class="nm-guide-step__note">Les identifiants console ne s'affichent qu'une fois : conservez-les immédiatement. La commande exige un fichier <code>config/.env</code> accessible en écriture et le support Argon2id.</p>
                    </div>
                </li>
                <li class="nm-guide-step">
                    <span class="nm-guide-step__number">02</span>
                    <div>
                        <p class="nm-guide-step__label">Préparer la reprise web</p>
                        <h2>Récupérez l'URL de l'assistant</h2>
                        <p>La commande vérifie l'état de l'installation et affiche l'adresse à ouvrir en HTTPS. Connectez-vous avec les identifiants console générés à l'étape précédente.</p>
                        <pre><code>php bin/console install:web</code></pre>
                        <p class="nm-guide-step__note">L'URL utilise <code>APP_URL</code> et se termine par <code>/?stat=install</code>. Le paramètre seul ne donne aucun droit d'accès.</p>
                    </div>
                </li>
                <li class="nm-guide-step">
                    <span class="nm-guide-step__number">03</span>
                    <div>
                        <p class="nm-guide-step__label">Dans le navigateur</p>
                        <h2>Configurez votre application</h2>
                        <p>Suivez les formulaires de l'assistant pour renseigner l'application, la base de données, le courrier, le WebSocket et le compte administrateur.</p>
                        <p class="nm-guide-step__note">N'exposez jamais les identifiants de base de données ou de console dans le navigateur, les journaux ou le dépôt.</p>
                    </div>
                </li>
                <li class="nm-guide-step">
                    <span class="nm-guide-step__number">04</span>
                    <div>
                        <p class="nm-guide-step__label">Migrations et données initiales</p>
                        <h2>Reprenez les étapes CLI</h2>
                        <p>Une fois les étapes web terminées, cette commande exécute les migrations et les seeders encore en attente. Elle demande une authentification console.</p>
                        <pre><code>php bin/console install:continue</code></pre>
                        <p class="nm-guide-step__note">Pour passer explicitement ces deux étapes, ajoutez <code>--skip</code>. Consultez l'état avec <code>php bin/console install:status</code>.</p>
                    </div>
                </li>
            </ol>

            <aside class="nm-guide__callout">
                <span class="nm-status-dot" aria-hidden="true"></span>
                <p>Une fois l'installation terminée, vérifiez l'état de maintenance et désactivez-la uniquement quand l'application est prête à être mise en service.</p>
                <code>php bin/console app:maintenance --disable</code>
            </aside>

            <div class="nm-guide__actions">
                <a class="nm-button nm-button--accent" href="/?stat=install">Ouvrir l'assistant <span aria-hidden="true">↗</span></a>
                <a class="nm-button nm-button--outline" href="/">Retour à l'accueil <span aria-hidden="true">←</span></a>
            </div>
        </div>
    </section>

    <footer class="nm-footer">
        <div class="nm-shell nm-footer__inner">
            <a class="nm-brand nm-brand--footer" href="/">
                <span class="nm-brand__mark" aria-hidden="true">NM</span>
                <span class="nm-brand__name">NM BASE FRAMEWORK</span>
                <span class="nm-version">V.3.0.1</span>
            </a>
            <p>Guide d'installation · Version 3.0.1</p>
            <a href="#top">Haut de page ↑</a>
        </div>
    </footer>
</div>
@endsection
