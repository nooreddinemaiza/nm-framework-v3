@extends('layouts.app')
@section('content')
<?php
$focus   = 'focus:outline-none focus-visible:ring-2 focus-visible:ring-[#ff7a1a] focus-visible:ring-offset-2 focus-visible:ring-offset-[#cfe8dc] dark:focus-visible:ring-offset-[#0c1c1a]';
$focusW  = 'focus:outline-none focus-visible:ring-2 focus-visible:ring-[#ff7a1a] focus-visible:ring-offset-2 focus-visible:ring-offset-white dark:focus-visible:ring-offset-[#143632]';
$article = 'min-w-0 space-y-16 text-base leading-7 [&_:not(pre)>code]:break-words [&_:not(pre)>code]:rounded [&_:not(pre)>code]:bg-[#10302c]/10 [&_:not(pre)>code]:px-1.5 [&_:not(pre)>code]:py-0.5 [&_:not(pre)>code]:font-mono [&_:not(pre)>code]:text-[0.85em] [&_:not(pre)>code]:font-bold dark:[&_:not(pre)>code]:bg-[#cfe8dc]/15';
$h2      = 'group flex flex-wrap items-center gap-2 break-words text-3xl font-extrabold [font-stretch:80%] sm:text-4xl';
$anchor  = 'rounded px-1 opacity-0 transition-opacity focus-visible:opacity-100 group-hover:opacity-100 ' . $focus;
$panel   = 'rounded-md bg-white p-6 shadow-[0_6px_0_#10302c] dark:bg-[#143632] dark:shadow-[0_6px_0_#3a5f59]';
$panelSm = 'rounded-md bg-white p-5 shadow-[0_4px_0_#10302c] dark:bg-[#143632] dark:shadow-[0_4px_0_#3a5f59]';
$step    = 'flex gap-4 rounded-md bg-white p-4 shadow-[0_4px_0_#10302c] dark:bg-[#143632] dark:shadow-[0_4px_0_#3a5f59]';
$stepNum = 'flex h-8 w-8 shrink-0 items-center justify-center rounded-md bg-[#ff7a1a] font-extrabold tabular-nums leading-none text-[#10302c]';
$noteInfo = 'flex gap-3 rounded-md border-2 border-dashed border-[#10302c] p-4 text-sm leading-6 dark:border-[#3a5f59]';
$noteWarn = 'flex gap-3 rounded-md bg-[#ff7a1a] p-4 text-sm leading-6 text-[#10302c] shadow-[0_4px_0_#10302c] dark:shadow-[0_4px_0_#3a5f59]';
$tableWrap = 'overflow-hidden rounded-md bg-white shadow-[0_6px_0_#10302c] dark:bg-[#143632] dark:shadow-[0_6px_0_#3a5f59]';
$thead   = 'bg-[#10302c] text-[#cfe8dc] dark:bg-[#cfe8dc] dark:text-[#0c1c1a]';
$tbody   = 'divide-y-2 divide-dashed divide-[#10302c]/25 dark:divide-[#cfe8dc]/25';
$tr      = 'transition-colors hover:bg-[#e4f3eb] dark:hover:bg-[#0c1c1a]';
$details = 'group rounded-md bg-white shadow-[0_4px_0_#10302c] dark:bg-[#143632] dark:shadow-[0_4px_0_#3a5f59]';
$summary = 'flex min-h-11 cursor-pointer list-none items-center justify-between gap-4 rounded-md px-5 py-3 font-bold [&::-webkit-details-marker]:hidden ' . $focusW;
$answer  = 'border-t-2 border-dashed border-[#10302c]/25 px-5 py-4 text-sm leading-6 dark:border-[#cfe8dc]/25';
$tocLink = '-ml-px block border-l-2 border-transparent py-1.5 pl-4 font-bold underline-offset-4 hover:underline ' . $focusW;
$sideLink = 'mt-4 inline-flex min-h-11 items-center gap-2 rounded text-sm font-bold underline underline-offset-4 ' . $focusW;
$documentationBase = rtrim((string) ($documentationBase ?? '/documentation'), '/');
?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Anybody:wdth,wght@50..150,100..900&display=swap">

@include('partials.site-nav', ['active' => 'documentation'])

<main class="min-h-screen bg-[#cfe8dc] text-[#10302c] antialiased dark:bg-[#0c1c1a] dark:text-[#cfe8dc] [font-family:Anybody,ui-sans-serif,system-ui,sans-serif]">
<div class="mx-auto max-w-7xl px-4 pb-24 pt-6 sm:px-6 lg:px-8">
    @include('partials.documentation-nav', ['activeDoc' => 'application', 'documentationBase' => $documentationBase])

    @include('partials.documentation-hero', [
        'crumb' => 'Application',
        'title' => 'Guide de l’application',
        'lead'  => 'De l’installation à l’exploitation quotidienne : les principales étapes et fonctionnalités.',
        'documentationBase' => $documentationBase,
    ])

    <div class="mt-16 grid gap-12 lg:grid-cols-[minmax(0,1fr)_15rem]">
        <article class="<?= $article ?>">

            <section id="installation" class="scroll-mt-24">
                <h2 class="<?= $h2 ?>">Installation <a href="#installation" aria-label="Lien vers cette section" class="<?= $anchor ?>">#</a></h2>
                <p class="mt-4 max-w-3xl">L’application nécessite PHP 8.1 ou supérieur, un serveur web pointant vers <code>public/</code> et un pilote PDO adapté à la base choisie. Node.js et npm ne sont nécessaires que pour reconstruire les styles.</p>
                <ol class="mt-6 space-y-4">
                    <li class="<?= $step ?>"><span class="<?= $stepNum ?>">1</span><span class="min-w-0 break-words">Configurez le serveur web avec <code>public/</code> comme racine, sans publier la racine du dépôt.</span></li>
                    <li class="<?= $step ?>"><span class="<?= $stepNum ?>">2</span><span class="min-w-0 break-words">Créez une base et un utilisateur dédiés si vous utilisez MySQL.</span></li>
                    <li class="<?= $step ?>"><span class="<?= $stepNum ?>">3</span><span class="min-w-0 break-words">Initialisez depuis la console du serveur avec <code>php bin/console install:init</code>. Conservez une seule fois les identifiants console affichés.</span></li>
                    <li class="<?= $step ?>"><span class="<?= $stepNum ?>">4</span><span class="min-w-0 break-words">Vérifiez avec <code>php bin/console install:status</code>, puis lancez <code>php bin/console install:web</code> pour obtenir l’URL de reprise.</span></li>
                    <li class="<?= $step ?>"><span class="<?= $stepNum ?>">5</span><span class="min-w-0 break-words">Ouvrez <code>APP_URL/?stat=install</code>, puis authentifiez-vous sur <code>/install/login</code>. L’assistant ne peut pas être initié directement depuis le navigateur.</span></li>
                    <li class="<?= $step ?>"><span class="<?= $stepNum ?>">6</span><span class="min-w-0 break-words">Configurez l’application, la base, les migrations, le courrier, le WebSocket et l’administrateur. <code>install:continue</code> peut traiter les migrations et seeders en CLI.</span></li>
                    <li class="<?= $step ?>"><span class="<?= $stepNum ?>">7</span><span class="min-w-0 break-words">Connectez-vous avec le compte administrateur créé une fois l’installation terminée.</span></li>
                </ol>
                <div role="note" class="<?= $noteWarn ?> mt-8">
                    <svg class="mt-0.5 h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.008v.008H12v-.008Z" /></svg>
                    <div class="min-w-0">
                        <p class="font-extrabold"><span class="sr-only">Attention : </span>Fichier sensible</p>
                        <p class="mt-1 break-words">La configuration d’installation est enregistrée dans <code>config/.env</code>. Ce fichier contient des secrets : il ne doit ni être accessible depuis le web ni être publié dans un dépôt.</p>
                    </div>
                </div>
            </section>

            <section id="premiers-pas" class="scroll-mt-24">
                <h2 class="<?= $h2 ?>">Premiers pas <a href="#premiers-pas" aria-label="Lien vers cette section" class="<?= $anchor ?>">#</a></h2>
                <ul class="mt-6 divide-y-2 divide-dashed divide-[#10302c]/25 overflow-hidden rounded-md bg-white shadow-[0_6px_0_#10302c] dark:divide-[#cfe8dc]/25 dark:bg-[#143632] dark:shadow-[0_6px_0_#3a5f59]">
                    <li class="flex flex-col gap-1 px-5 py-4 sm:flex-row sm:items-center sm:justify-between"><span class="font-bold">Connexion</span><code>/connexion</code></li>
                    <li class="flex flex-col gap-1 px-5 py-4 sm:flex-row sm:items-center sm:justify-between"><span><span class="font-bold">Tableau de bord</span> <span class="text-sm opacity-75">selon les rôles et permissions du compte</span></span><code>/dashboard/</code></li>
                    <li class="flex flex-col gap-1 px-5 py-4 sm:flex-row sm:items-center sm:justify-between"><span><span class="font-bold">Compte et adhésions aux groupes</span> <span class="text-sm opacity-75">notamment les groupes</span></span><span><code>/account/</code> · <code>/account/groups/</code></span></li>
                    <li class="flex flex-col gap-1 px-5 py-4 sm:flex-row sm:items-center sm:justify-between"><span class="font-bold">Gestion administrative des groupes</span><code>/dashboard/groups/</code></li>
                </ul>
            </section>

            <section id="fonctionnalites" class="scroll-mt-24">
                <h2 class="<?= $h2 ?>">Fonctionnalités <a href="#fonctionnalites" aria-label="Lien vers cette section" class="<?= $anchor ?>">#</a></h2>
                <div class="mt-6 grid gap-6 sm:grid-cols-2">
                    <div class="<?= $panelSm ?>">
                        <span class="flex h-10 w-10 items-center justify-center rounded-md bg-[#ff7a1a] text-[#10302c]"><svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75m-3-7.036A11.959 11.959 0 0 1 3.598 6 11.99 11.99 0 0 0 3 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285Z" /></svg></span>
                        <h3 class="mt-4 break-words text-xl font-extrabold leading-none [font-stretch:75%]">Comptes et sécurité</h3>
                        <p class="mt-2 text-sm leading-6">Connexion, récupération de compte, vérification e-mail, profil, sessions et authentification TOTP à deux facteurs.</p>
                    </div>
                    <div class="<?= $panelSm ?>">
                        <span class="flex h-10 w-10 items-center justify-center rounded-md bg-[#ff7a1a] text-[#10302c]"><svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M20.25 8.511c.884.284 1.5 1.128 1.5 2.097v4.286c0 1.136-.847 2.1-1.98 2.193-.34.027-.68.052-1.02.072v3.091l-3-3c-1.354 0-2.694-.055-4.02-.163a2.115 2.115 0 0 1-.825-.242m9.345-8.334a2.126 2.126 0 0 0-.476-.095 48.64 48.64 0 0 0-8.048 0c-1.131.094-1.976 1.057-1.976 2.192v4.286c0 .837.46 1.58 1.155 1.951m9.345-8.334V6.637c0-1.621-1.152-3.026-2.76-3.235A48.455 48.455 0 0 0 11.25 3c-2.115 0-4.198.137-6.24.402-1.608.209-2.76 1.614-2.76 3.235v6.226c0 1.621 1.152 3.026 2.76 3.235.577.075 1.157.14 1.74.194V21l4.155-4.155" /></svg></span>
                        <h3 class="mt-4 break-words text-xl font-extrabold leading-none [font-stretch:75%]">Groupes et conversations</h3>
                        <p class="mt-2 text-sm leading-6">Gestion des adhésions et conversations, avec des politiques d’accès aux messages et aux médias.</p>
                    </div>
                    <div class="<?= $panelSm ?>">
                        <span class="flex h-10 w-10 items-center justify-center rounded-md bg-[#ff7a1a] text-[#10302c]"><svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 0 0 5.454-1.31A8.967 8.967 0 0 1 18 9.75V9A6 6 0 0 0 6 9v.75a8.967 8.967 0 0 1-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 0 1-5.714 0m5.714 0a3 3 0 1 1-5.714 0" /></svg></span>
                        <h3 class="mt-4 break-words text-xl font-extrabold leading-none [font-stretch:75%]">Notifications</h3>
                        <p class="mt-2 text-sm leading-6">Consultation des notifications du compte et outils distincts pour leur gestion administrative.</p>
                    </div>
                    <div class="<?= $panelSm ?>">
                        <span class="flex h-10 w-10 items-center justify-center rounded-md bg-[#ff7a1a] text-[#10302c]"><svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5.25 14.25h13.5m-13.5 0a3 3 0 0 1-3-3m3 3a3 3 0 1 0 0 6h13.5a3 3 0 1 0 0-6m-16.5-3a3 3 0 0 1 3-3h13.5a3 3 0 0 1 3 3m-19.5 0a4.5 4.5 0 0 1 .9-2.7L5.737 5.1a3.375 3.375 0 0 1 2.7-1.35h7.126c1.062 0 2.062.5 2.7 1.35l2.587 3.45a4.5 4.5 0 0 1 .9 2.7m0 0a3 3 0 0 1-3 3m0 3h.008v.008h-.008v-.008Zm0-6h.008v.008h-.008v-.008Zm-3 6h.008v.008h-.008v-.008Zm0-6h.008v.008h-.008v-.008Z" /></svg></span>
                        <h3 class="mt-4 break-words text-xl font-extrabold leading-none [font-stretch:75%]">Administration et temps réel</h3>
                        <p class="mt-2 text-sm leading-6">Utilisateurs, rôles, permissions, réglages et maintenance. Le serveur WebSocket est un processus séparé.</p>
                    </div>
                </div>
            </section>

            <section id="configuration" class="scroll-mt-24">
                <h2 class="<?= $h2 ?>">Configuration essentielle <a href="#configuration" aria-label="Lien vers cette section" class="<?= $anchor ?>">#</a></h2>
                <p class="mt-4 max-w-3xl">Les réglages propres au déploiement sont gérés dans l’environnement de l’application et par les écrans prévus à cet effet.</p>
                <div class="<?= $tableWrap ?> mt-6">
                    <div class="overflow-x-auto [scrollbar-width:thin] <?= $focusW ?>" role="region" tabindex="0" aria-label="Tableau des réglages de configuration">
                        <table class="w-full min-w-[32rem] text-left text-sm">
                            <thead class="<?= $thead ?>">
                                <tr><th scope="col" class="px-5 py-3 font-bold">Domaine</th><th scope="col" class="px-5 py-3 font-bold">Exemples</th></tr>
                            </thead>
                            <tbody class="<?= $tbody ?>">
                                <tr class="<?= $tr ?>"><td class="px-5 py-3.5 font-bold">Application</td><td class="px-5 py-3.5"><code>APP_NAME</code>, <code>APP_URL</code>, <code>APP_ENV</code>, <code>APP_DEBUG</code></td></tr>
                                <tr class="<?= $tr ?>"><td class="px-5 py-3.5 font-bold">Base de données</td><td class="px-5 py-3.5"><code>DB_ON</code>, <code>DB_DRIVER</code>, <code>DB_HOST</code>, <code>DB_DATABASE</code></td></tr>
                                <tr class="<?= $tr ?>"><td class="px-5 py-3.5 font-bold">Courrier et sessions</td><td class="px-5 py-3.5"><code>MAIL_ON</code>, <code>MAIL_DRIVER</code>, <code>SESSION_LIFETIME</code></td></tr>
                                <tr class="<?= $tr ?>"><td class="px-5 py-3.5 font-bold">Temps réel</td><td class="px-5 py-3.5"><code>REALTIME_BIND</code>, <code>REALTIME_ALLOWED_ORIGINS</code>, <code>REALTIME_TICKET_SECRET</code></td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div role="note" class="<?= $noteInfo ?> mt-8">
                    <svg class="mt-0.5 h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m11.25 11.25.041-.02a.75.75 0 0 1 1.063.852l-.708 2.836a.75.75 0 0 0 1.063.853l.041-.021M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9-3.75h.008v.008H12V8.25Z" /></svg>
                    <p class="min-w-0"><span class="sr-only">Information : </span>En production, désactivez le mode debug, utilisez HTTPS et conservez les secrets dans l’environnement du serveur.</p>
                </div>
            </section>

            <section id="exploitation" class="scroll-mt-24">
                <h2 class="<?= $h2 ?>">Exploitation et maintenance <a href="#exploitation" aria-label="Lien vers cette section" class="<?= $anchor ?>">#</a></h2>
                <ul class="<?= $panel ?> mt-6 list-disc space-y-3 pl-10 marker:text-[#10302c] dark:marker:text-[#cfe8dc]">
                    <li>Sauvegardez la base et les données persistantes de <code>storage/</code>, puis testez la restauration.</li>
                    <li>Consultez les journaux sous <code>storage/logs/</code> en cas d’erreur.</li>
                    <li>Le serveur WebSocket doit être démarré et surveillé comme un processus séparé. <code>config/ws-config.service</code> est un exemple systemd à adapter.</li>
                    <li>Après une modification des styles, lancez <code>npm run build</code> ; utilisez <code>npm run watch</code> durant le développement.</li>
                </ul>
            </section>

            <section id="depannage" class="scroll-mt-24">
                <h2 class="<?= $h2 ?>">Dépannage <a href="#depannage" aria-label="Lien vers cette section" class="<?= $anchor ?>">#</a></h2>
                <div class="mt-6 space-y-5">
                    <details class="<?= $details ?>">
                        <summary class="<?= $summary ?>">
                            L’assistant ne s’ouvre pas
                            <svg class="h-5 w-5 shrink-0 transition-transform group-open:rotate-180" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" /></svg>
                        </summary>
                        <p class="<?= $answer ?>">L’assistant ne s’ouvre pas directement avant l’initialisation console. Lancez <code>php bin/console install:init</code>, vérifiez <code>install:status</code>, puis utilisez <code>install:web</code> pour obtenir <code>APP_URL/?stat=install</code>.</p>
                    </details>
                    <details class="<?= $details ?>">
                        <summary class="<?= $summary ?>">
                            La base de données est inaccessible
                            <svg class="h-5 w-5 shrink-0 transition-transform group-open:rotate-180" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" /></svg>
                        </summary>
                        <p class="<?= $answer ?>">Vérifiez le pilote PDO, les paramètres DB, les identifiants et l’accès réseau.</p>
                    </details>
                    <details class="<?= $details ?>">
                        <summary class="<?= $summary ?>">
                            Les courriels n’arrivent pas
                            <svg class="h-5 w-5 shrink-0 transition-transform group-open:rotate-180" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" /></svg>
                        </summary>
                        <p class="<?= $answer ?>">Vérifiez l’activation du courrier et les paramètres du fournisseur, puis utilisez le test dans le tableau de bord.</p>
                    </details>
                    <details class="<?= $details ?>">
                        <summary class="<?= $summary ?>">
                            Le temps réel ne répond pas
                            <svg class="h-5 w-5 shrink-0 transition-transform group-open:rotate-180" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" /></svg>
                        </summary>
                        <p class="<?= $answer ?>">Vérifiez le processus WebSocket, le port, les origines autorisées et le secret de ticket.</p>
                    </details>
                </div>
            </section>
        </article>

        <aside class="order-first lg:order-last lg:sticky lg:top-24 lg:self-start">
            <nav class="<?= $panelSm ?>" aria-label="Sur cette page">
                <p class="text-xl font-extrabold [font-stretch:80%]">Sur cette page</p>
                <ul class="mt-4 space-y-0.5 border-l border-[#10302c]/25 text-sm dark:border-[#cfe8dc]/25">
                    <li><a data-toc href="#installation" class="<?= $tocLink ?>">Installation</a></li>
                    <li><a data-toc href="#premiers-pas" class="<?= $tocLink ?>">Premiers pas</a></li>
                    <li><a data-toc href="#fonctionnalites" class="<?= $tocLink ?>">Fonctionnalités</a></li>
                    <li><a data-toc href="#configuration" class="<?= $tocLink ?>">Configuration</a></li>
                    <li><a data-toc href="#exploitation" class="<?= $tocLink ?>">Exploitation</a></li>
                    <li><a data-toc href="#depannage" class="<?= $tocLink ?>">Dépannage</a></li>
                </ul>
                <a href="<?= htmlspecialchars($documentationBase . '/developpeur', ENT_QUOTES, 'UTF-8') ?>" class="<?= $sideLink ?>">Guide développeur <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" /></svg></a>
            </nav>
        </aside>
    </div>
</div>
</main>
@include('partials.documentation-scrollspy')
@endsection