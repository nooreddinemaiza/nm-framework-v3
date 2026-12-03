@extends('layouts.app')
@title(($appName ?? 'NM Framework') . ' - Welcome')
@push('head')
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Anybody:wdth,wght@50..150,100..900&display=swap">
<link rel="stylesheet" href="/assets/css/nm-welcome.css?v=20261202-installed-home">
<script src="/assets/js/nm-welcome.js" defer></script>
@endpush
@section('content')
<div class="nm-home" id="top">
    <header class="nm-header">
        <div class="nm-shell nm-header__inner">
            <a class="nm-brand" href="/" aria-label="NM Base Framework, accueil">
                <span class="nm-brand__mark" aria-hidden="true">NM</span>
                <span class="nm-brand__name">NM BASE FRAMEWORK</span>
                <span class="nm-version">V.3.0.1</span>
            </a>
            <nav class="nm-nav" aria-label="Navigation principale">
                <a href="#services">Services</a>
                <a href="#about">À propos</a>
                @if($appInstalled ?? false)
                <a href="/connexion/">Connexion</a>
                @else
                <a href="#installation">Installation</a>
                @endif
            </nav>
            @if($appInstalled ?? false)
            <a class="nm-header__cta" href="/connexion/">Accéder à mon espace <span aria-hidden="true">↗</span></a>
            @else
            <a class="nm-header__cta" href="#installation">Commencer <span aria-hidden="true">↗</span></a>
            @endif
        </div>
    </header>

    <section class="nm-hero" id="home" aria-labelledby="nm-hero-title">
        <div class="nm-shell nm-hero__grid">
            <div class="nm-hero__copy">
                <p class="nm-eyebrow"><span class="nm-status-dot" aria-hidden="true"></span> Framework PHP orienté objet</p>
                <h1 id="nm-hero-title">Bienvenue dans<br><em>votre atelier PHP.</em></h1>
                <p class="nm-hero__lead">
                    Un socle modulaire pour construire des applications claires, fiables et prêtes à grandir.
                    <strong>NM Base Framework</strong> réunit les outils essentiels sans vous imposer une architecture opaque.
                </p>
                <div class="nm-hero__actions">
                    @if($appInstalled ?? false)
                    <a class="nm-button nm-button--accent" href="/connexion/">Accéder à mon espace <span aria-hidden="true">↗</span></a>
                    <a class="nm-text-link" href="#services">Découvrir les services <span aria-hidden="true">↓</span></a>
                    @else
                    <a class="nm-button nm-button--accent" href="#services">Explorer les services <span aria-hidden="true">↓</span></a>
                    <a class="nm-text-link" href="#about">Rencontrer le créateur <span aria-hidden="true">↗</span></a>
                    @endif
                </div>
                <p class="nm-hero__note"><span>PHP</span> <span>PSR-4</span> <span>MySQL · PostgreSQL · SQLite</span></p>
            </div>

            <div class="nm-terminal" aria-label="{{ ($appInstalled ?? false) ? 'État de la plateforme' : 'Exemple de commandes d’installation' }}">
                <div class="nm-terminal__bar">
                    <span class="nm-terminal__dots" aria-hidden="true"><i></i><i></i><i></i></span>
                    <span>nm@framework: ~/app</span>
                    @if($appInstalled ?? false)
                    <span class="nm-terminal__ready">ACTIVE</span>
                    @else
                    <span class="nm-terminal__ready">READY</span>
                    @endif
                </div>
                <div class="nm-terminal__body">
                    @if($appInstalled ?? false)
                    <p class="nm-terminal__comment"># votre plateforme est prête</p>
                    <p><span class="nm-terminal__prompt">›</span> NM Base Framework</p>
                    <p class="nm-terminal__output">Installation terminée.</p>
                    <p class="nm-terminal__comment nm-terminal__gap"># accéder à votre espace</p>
                    <p><span class="nm-terminal__prompt">›</span> /connexion/</p>
                    <p class="nm-terminal__output">Authentification sécurisée · Accès selon vos permissions</p>
                    @else
                    <p class="nm-terminal__comment"># initialiser votre environnement</p>
                    <p><span class="nm-terminal__prompt">$</span> php bin/console install:init</p>
                    <p class="nm-terminal__output">Installation initialisée.</p>
                    <p class="nm-terminal__comment nm-terminal__gap"># ouvrir l'assistant web</p>
                    <p><span class="nm-terminal__prompt">$</span> php bin/console install:web</p>
                    <p class="nm-terminal__output">URL prête · HTTPS recommandé</p>
                    @endif
                    <div class="nm-terminal__footer">
                        @if($appInstalled ?? false)
                        <span><i aria-hidden="true"></i> plateforme opérationnelle</span>
                        @else
                        <span><i aria-hidden="true"></i> noyau opérationnel</span>
                        @endif
                        <span>v3.0.1</span>
                    </div>
                </div>
                <span class="nm-terminal__orbit nm-terminal__orbit--one" aria-hidden="true"></span>
                <span class="nm-terminal__orbit nm-terminal__orbit--two" aria-hidden="true"></span>
            </div>
        </div>
        <div class="nm-hero__index" aria-hidden="true"><span>01</span> / BASE</div>
    </section>

    <section class="nm-services nm-section" id="services" aria-labelledby="nm-services-title">
        <div class="nm-shell">
            <div class="nm-section-head">
                <div>
                    <p class="nm-eyebrow">Un noyau, plusieurs possibilités</p>
                    <h2 id="nm-services-title">Les briques<br><em>de votre prochaine idée.</em></h2>
                </div>
                <p class="nm-section-head__aside">Des outils autonomes, réunis dans un framework conçu pour rester lisible.</p>
            </div>

            <div class="nm-services-grid" role="list" aria-label="Fonctionnalités du framework">
                <article class="nm-service-card" data-service-card data-service-index="0" role="listitem">
                    <div class="nm-service-card__top"><span data-service-icon aria-hidden="true">↗</span><span data-service-number>01</span></div>
                    <p class="nm-service-card__label" data-service-label>ROUTING</p>
                    <h3 data-service-title>Routes & middleware</h3>
                    <p data-service-description>Un routage expressif avec groupes, contrôleurs, middleware et cache.</p>
                </article>
                <article class="nm-service-card" data-service-card data-service-index="1" role="listitem">
                    <div class="nm-service-card__top"><span data-service-icon aria-hidden="true">⌘</span><span data-service-number>02</span></div>
                    <p class="nm-service-card__label" data-service-label>CONTAINER</p>
                    <h3 data-service-title>Injection de dépendances</h3>
                    <p data-service-description>Un conteneur clair et des service providers pour composer l'application.</p>
                </article>
                <article class="nm-service-card" data-service-card data-service-index="2" role="listitem">
                    <div class="nm-service-card__top"><span data-service-icon aria-hidden="true">▤</span><span data-service-number>03</span></div>
                    <p class="nm-service-card__label" data-service-label>DATABASE</p>
                    <h3 data-service-title>Base de données</h3>
                    <p data-service-description>Query builder, migrations et support MySQL, PostgreSQL et SQLite.</p>
                </article>
                <article class="nm-service-card" data-service-card data-service-index="3" role="listitem">
                    <div class="nm-service-card__top"><span data-service-icon aria-hidden="true">◈</span><span data-service-number>04</span></div>
                    <p class="nm-service-card__label" data-service-label>SECURITY</p>
                    <h3 data-service-title>Auth & autorisations</h3>
                    <p data-service-description>Sessions, tokens, JWT, 2FA, gates et policies pour sécuriser les accès.</p>
                </article>
                <article class="nm-service-card" data-service-card data-service-index="4" role="listitem">
                    <div class="nm-service-card__top"><span data-service-icon aria-hidden="true">▧</span><span data-service-number>05</span></div>
                    <p class="nm-service-card__label" data-service-label>VIEW ENGINE</p>
                    <h3 data-service-title>Vues composables</h3>
                    <p data-service-description>Layouts, composants, partials, assets et cache de templates.</p>
                </article>
                <article class="nm-service-card" data-service-card data-service-index="5" role="listitem">
                    <div class="nm-service-card__top"><span data-service-icon aria-hidden="true">⌁</span><span data-service-number>06</span></div>
                    <p class="nm-service-card__label" data-service-label>SERVICE REGISTRY</p>
                    <h3 data-service-title>Services indépendants</h3>
                    <p data-service-description>Découverte et gestion de modules installables, sans dépendance Composer.</p>
                </article>
            </div>
            <p class="nm-services__foot"><span class="nm-status-dot" aria-hidden="true"></span> Le catalogue évolue — laissez les modules défiler.</p>
        </div>
    </section>

    <section class="nm-profile nm-section" id="about" aria-labelledby="nm-profile-title">
        <div class="nm-shell nm-profile__grid">
            <div class="nm-profile__copy">
                <p class="nm-eyebrow">Derrière le framework</p>
                <h2 id="nm-profile-title">Nour-eddine<br><em>Maiza.</em></h2>
                <p class="nm-profile__role">Administrateur systèmes & réseaux · Développeur PHP</p>
                <p class="nm-profile__bio">
                    Je conçois des solutions web orientées réseaux : interfaces d'administration,
                    outils de supervision et plateformes métier. NM Base Framework est le socle
                    que j'ai créé pour donner vie à ces projets, avec une approche PHP orientée objet.
                </p>
                <blockquote>« Relier le code aux besoins réels du terrain. »</blockquote>
                <div class="nm-social-links" aria-label="Retrouver Nour-eddine en ligne">
                    <a href="https://github.com/nooreddinemaiza" target="_blank" rel="noopener noreferrer">GitHub <span aria-hidden="true">↗</span></a>
                    <a href="https://linkedin.com/in/nooreddinemaiza" target="_blank" rel="noopener noreferrer">LinkedIn <span aria-hidden="true">↗</span></a>
                    <a href="https://nooreddinemaiza.github.io/" target="_blank" rel="noopener noreferrer">Site web <span aria-hidden="true">↗</span></a>
                </div>
            </div>
            <figure class="nm-profile__portrait">
                <div class="nm-profile__photo-frame">
                    <img src="/assets/image/nooreddine-maiza.png" alt="Portrait de Nour-eddine Maiza" width="460" height="460" loading="lazy" decoding="async">
                    <span class="nm-profile__photo-index" aria-hidden="true">NM / 01</span>
                </div>
                <figcaption><span>Salé, Maroc</span><span>SysAdmin · PHP</span></figcaption>
            </figure>
        </div>
    </section>

    @if($appInstalled ?? false)
    <section class="nm-install nm-section nm-ready" id="access" aria-labelledby="nm-install-title">
        <div class="nm-shell">
            <div class="nm-install__intro">
                <p class="nm-eyebrow">Installation terminée</p>
                <h2 id="nm-install-title">Votre plateforme<br><em>est prête.</em></h2>
                <p>Le framework est configuré. Connectez-vous pour accéder aux espaces et outils autorisés pour votre compte.</p>
            </div>
            <div class="nm-ready__panel">
                <div class="nm-ready__status">
                    <span class="nm-status-dot" aria-hidden="true"></span>
                    <strong>NM Base Framework est opérationnel</strong>
                    <p>Retrouvez les fonctionnalités du framework et poursuivez votre travail depuis votre espace.</p>
                </div>
                <a class="nm-button nm-button--accent" href="/connexion/">Se connecter <span aria-hidden="true">↗</span></a>
            </div>
        </div>
    </section>
    @else
    <section class="nm-install nm-section" id="installation" aria-labelledby="nm-install-title">
        <div class="nm-shell">
            <div class="nm-install__intro">
                <p class="nm-eyebrow">Votre premier lancement</p>
                <h2 id="nm-install-title">Prêt à poser<br><em>la première brique ?</em></h2>
                <p>L'installation commence dans le terminal du serveur. Gardez les identifiants générés à portée de main.</p>
            </div>
            <div class="nm-install__steps">
                <article class="nm-install-step">
                    <span class="nm-install-step__number">01</span>
                    <h3>Initialiser</h3>
                    <p>Depuis la racine du projet sur le serveur :</p>
                    <code>php bin/console install:init</code>
                </article>
                <article class="nm-install-step">
                    <span class="nm-install-step__number">02</span>
                    <h3>Ouvrir l'assistant</h3>
                    <p>La commande affiche l'URL de reprise sécurisée :</p>
                    <code>php bin/console install:web</code>
                </article>
                <article class="nm-install-step">
                    <span class="nm-install-step__number">03</span>
                    <h3>Configurer</h3>
                    <p>Suivez les étapes web, puis reprenez migrations et seeders en CLI si demandé.</p>
                    <code>php bin/console install:continue</code>
                </article>
            </div>
            <div class="nm-install__actions">
                <a class="nm-button nm-button--accent" href="/?stat=install">Accéder à l'assistant <span aria-hidden="true">↗</span></a>
                <a class="nm-button nm-button--outline" href="/documentation/installation">Lire le guide d'installation <span aria-hidden="true">→</span></a>
                <p>À exécuter après <code>install:init</code> sur le serveur.</p>
            </div>
        </div>
    </section>
    @endif

    <footer class="nm-footer">
        <div class="nm-shell nm-footer__inner">
            <a class="nm-brand nm-brand--footer" href="/">
                <span class="nm-brand__mark" aria-hidden="true">NM</span>
                <span class="nm-brand__name">NM BASE FRAMEWORK</span>
                <span class="nm-version">V.3.0.1</span>
            </a>
            <p>Un framework maison, conçu pour bâtir des applications qui comptent.</p>
            <a href="#home">Retour en haut ↑</a>
        </div>
    </footer>
</div>
@endsection
