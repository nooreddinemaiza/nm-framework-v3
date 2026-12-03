@extends('layouts.app')
@section('content')
<?php
$focus   = 'focus:outline-none focus-visible:ring-2 focus-visible:ring-[#ff7a1a] focus-visible:ring-offset-2 focus-visible:ring-offset-[#cfe8dc] dark:focus-visible:ring-offset-[#0c1c1a]';
$focusW  = 'focus:outline-none focus-visible:ring-2 focus-visible:ring-[#ff7a1a] focus-visible:ring-offset-2 focus-visible:ring-offset-white dark:focus-visible:ring-offset-[#143632]';
$article = 'min-w-0 space-y-16 text-base leading-7 [&_:not(pre)>code]:break-words [&_:not(pre)>code]:rounded [&_:not(pre)>code]:bg-[#10302c]/10 [&_:not(pre)>code]:px-1.5 [&_:not(pre)>code]:py-0.5 [&_:not(pre)>code]:font-mono [&_:not(pre)>code]:text-[0.85em] [&_:not(pre)>code]:font-bold dark:[&_:not(pre)>code]:bg-[#cfe8dc]/15';
$h2      = 'group flex flex-wrap items-center gap-2 break-words text-3xl font-extrabold [font-stretch:80%] sm:text-4xl';
$anchor  = 'rounded px-1 opacity-0 transition-opacity focus-visible:opacity-100 group-hover:opacity-100 ' . $focus;
$panelSm = 'rounded-md bg-white p-5 shadow-[0_4px_0_#10302c] dark:bg-[#143632] dark:shadow-[0_4px_0_#3a5f59]';
$step    = 'flex gap-4 rounded-md bg-white p-4 shadow-[0_4px_0_#10302c] dark:bg-[#143632] dark:shadow-[0_4px_0_#3a5f59]';
$stepNum = 'flex h-8 w-8 shrink-0 items-center justify-center rounded-md bg-[#ff7a1a] font-extrabold tabular-nums leading-none text-[#10302c]';
$noteInfo = 'flex gap-3 rounded-md border-2 border-dashed border-[#10302c] p-4 text-sm leading-6 dark:border-[#3a5f59]';
$noteWarn = 'flex gap-3 rounded-md bg-[#ff7a1a] p-4 text-sm leading-6 text-[#10302c] shadow-[0_4px_0_#10302c] dark:shadow-[0_4px_0_#3a5f59]';
$tableWrap = 'overflow-hidden rounded-md bg-white shadow-[0_6px_0_#10302c] dark:bg-[#143632] dark:shadow-[0_6px_0_#3a5f59]';
$thead   = 'bg-[#10302c] text-[#cfe8dc] dark:bg-[#cfe8dc] dark:text-[#0c1c1a]';
$tbody   = 'divide-y-2 divide-dashed divide-[#10302c]/25 dark:divide-[#cfe8dc]/25';
$tr      = 'transition-colors hover:bg-[#e4f3eb] dark:hover:bg-[#0c1c1a]';
$codeFig = 'overflow-hidden rounded-md bg-[#10302c] text-[#cfe8dc] shadow-[0_6px_0_#3a5f59] dark:bg-[#143632]';
$tocLink = '-ml-px block border-l-2 border-transparent py-1.5 pl-4 font-bold underline-offset-4 hover:underline ' . $focusW;
$sideLink = 'mt-4 inline-flex min-h-11 items-center gap-2 rounded text-sm font-bold underline underline-offset-4 ' . $focusW;
$documentationBase = rtrim((string) ($documentationBase ?? '/documentation'), '/');
$check   = 'mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded bg-[#ff7a1a] text-[#10302c]';
?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Anybody:wdth,wght@50..150,100..900&display=swap">

@include('partials.site-nav', ['active' => 'documentation'])

<main class="min-h-screen bg-[#cfe8dc] text-[#10302c] antialiased dark:bg-[#0c1c1a] dark:text-[#cfe8dc] [font-family:Anybody,ui-sans-serif,system-ui,sans-serif]">
<div class="mx-auto max-w-7xl px-4 pb-24 pt-6 sm:px-6 lg:px-8">
    @include('partials.documentation-nav', ['activeDoc' => 'developpeur', 'documentationBase' => $documentationBase])

    @include('partials.documentation-hero', [
        'crumb' => 'Développeur',
        'title' => 'Guide du développeur',
        'lead'  => 'Les repères essentiels pour comprendre l’architecture et faire évoluer l’application.',
        'documentationBase' => $documentationBase,
    ])

    <div class="mt-16 grid gap-12 lg:grid-cols-[minmax(0,1fr)_15rem]">
        <article class="<?= $article ?>">

            <section id="environnement" class="scroll-mt-24">
                <h2 class="<?= $h2 ?>">Environnement de développement <a href="#environnement" aria-label="Lien vers cette section" class="<?= $anchor ?>">#</a></h2>
                <p class="mt-4 max-w-3xl">Préparez PHP 8.1 ou supérieur, le pilote PDO nécessaire et une installation locale accessible via un serveur web configuré sur <code>public/</code>. Node.js/npm sont requis pour compiler les styles Tailwind.</p>
                <figure class="<?= $codeFig ?> mt-6">
                    <figcaption class="flex items-center gap-2 border-b-2 border-dashed border-[#cfe8dc]/25 px-4 py-2.5">
                        <span class="h-2.5 w-2.5 rounded-full bg-[#cfe8dc]/30"></span><span class="h-2.5 w-2.5 rounded-full bg-[#cfe8dc]/30"></span><span class="h-2.5 w-2.5 rounded-full bg-[#cfe8dc]/30"></span>
                        <span class="ml-2 font-mono text-xs font-bold opacity-75">terminal</span>
                    </figcaption>
                    <pre class="overflow-x-auto p-5 font-mono text-sm leading-6 [scrollbar-width:thin]"><code><span class="select-none text-[#ff7a1a]">$ </span>npm run build
<span class="select-none text-[#ff7a1a]">$ </span>npm run watch</code></pre>
                </figure>
                <p class="mt-6 max-w-3xl">Les sources CSS sont dans <code>storage/files/global.css</code> et la sortie générée dans <code>public/assets/css/tailwind.css</code>.</p>
            </section>

            <section id="architecture" class="scroll-mt-24">
                <h2 class="<?= $h2 ?>">Architecture du dépôt <a href="#architecture" aria-label="Lien vers cette section" class="<?= $anchor ?>">#</a></h2>
                <div class="<?= $tableWrap ?> mt-6">
                    <div class="overflow-x-auto [scrollbar-width:thin] <?= $focusW ?>" role="region" tabindex="0" aria-label="Tableau de l’architecture du dépôt">
                        <table class="w-full min-w-[34rem] text-left text-sm">
                            <thead class="<?= $thead ?>">
                                <tr><th scope="col" class="px-5 py-3 font-bold">Chemin</th><th scope="col" class="px-5 py-3 font-bold">Rôle</th></tr>
                            </thead>
                            <tbody class="<?= $tbody ?>">
                                <tr class="<?= $tr ?>"><td class="px-5 py-3.5"><code>public/index.php</code></td><td class="px-5 py-3.5">Point d’entrée HTTP, configuration et routes.</td></tr>
                                <tr class="<?= $tr ?>"><td class="px-5 py-3.5"><code>src/App/</code></td><td class="px-5 py-3.5">Code métier : contrôleurs, modèles, services, migrations, seeders et événements.</td></tr>
                                <tr class="<?= $tr ?>"><td class="px-5 py-3.5"><code>src/Core/</code></td><td class="px-5 py-3.5">Framework : HTTP, routage, base de données, sécurité, vues et WebSocket.</td></tr>
                                <tr class="<?= $tr ?>"><td class="px-5 py-3.5"><code>storage/templates/views/</code></td><td class="px-5 py-3.5">Vues de l’application et du tableau de bord.</td></tr>
                                <tr class="<?= $tr ?>"><td class="px-5 py-3.5"><code>storage/files/</code></td><td class="px-5 py-3.5">Fichiers applicatifs, locales et sources de styles.</td></tr>
                                <tr class="<?= $tr ?>"><td class="px-5 py-3.5"><code>storage/logs/</code>, <code>storage/cache/</code></td><td class="px-5 py-3.5">Journaux et cache générés.</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                <p class="mt-6 max-w-3xl">L’autoloader du projet charge les espaces de noms <code>Core\\</code> et <code>App\\</code>. Composer est un pont facultatif si <code>vendor/autoload.php</code> est présent.</p>
            </section>

            <section id="requete" class="scroll-mt-24">
                <h2 class="<?= $h2 ?>">Cycle d’une requête <a href="#requete" aria-label="Lien vers cette section" class="<?= $anchor ?>">#</a></h2>
                <ol class="mt-6 space-y-4">
                    <li class="<?= $step ?>"><span class="<?= $stepNum ?>">1</span><span class="min-w-0 break-words">Le serveur web transmet la requête à <code>public/index.php</code>.</span></li>
                    <li class="<?= $step ?>"><span class="<?= $stepNum ?>">2</span><span class="min-w-0 break-words">L’autoloader charge <code>App\Application</code>, qui étend l’application du noyau.</span></li>
                    <li class="<?= $step ?>"><span class="<?= $stepNum ?>">3</span><span class="min-w-0 break-words">Le bootstrapper de base de données initialise la connexion si <code>DB_ON</code> est activé.</span></li>
                    <li class="<?= $step ?>"><span class="<?= $stepNum ?>">4</span><span class="min-w-0 break-words">Les routes et middlewares dirigent la requête vers les contrôleurs et services applicatifs.</span></li>
                    <li class="<?= $step ?>"><span class="<?= $stepNum ?>">5</span><span class="min-w-0 break-words">Les contrôleurs rendent les vues depuis <code>storage/templates/views/</code> ou retournent une réponse HTTP.</span></li>
                </ol>
            </section>

            <section id="routes" class="scroll-mt-24">
                <h2 class="<?= $h2 ?>">Ajouter une page ou une action <a href="#routes" aria-label="Lien vers cette section" class="<?= $anchor ?>">#</a></h2>
                <ol class="mt-6 space-y-4">
                    <li class="<?= $step ?>"><span class="<?= $stepNum ?>">1</span><span class="min-w-0 break-words">Créez ou adaptez un contrôleur sous <code>src/App/Controllers/</code>.</span></li>
                    <li class="<?= $step ?>"><span class="<?= $stepNum ?>">2</span><span class="min-w-0 break-words">Déclarez la route dans le fichier fonctionnel concerné de <code>routes/</code> (<code>install.php</code>, <code>public.php</code>, <code>application.php</code> ou <code>dashboard.php</code>).</span></li>
                    <li class="<?= $step ?>"><span class="<?= $stepNum ?>">3</span><span class="min-w-0 break-words">Ajoutez authentification, autorisation, limitation de débit et protection CSRF aux mutations, selon le besoin.</span></li>
                    <li class="<?= $step ?>"><span class="<?= $stepNum ?>">4</span><span class="min-w-0 break-words">Ajoutez une vue si nécessaire dans <code>storage/templates/views/</code>.</span></li>
                    <li class="<?= $step ?>"><span class="<?= $stepNum ?>">5</span><span class="min-w-0 break-words">Vérifiez le comportement avec et sans session ainsi qu’avec des permissions différentes.</span></li>
                </ol>
            </section>

            <section id="services" class="scroll-mt-24">
                <h2 class="<?= $h2 ?>">Services indépendants <a href="#services" aria-label="Lien vers cette section" class="<?= $anchor ?>">#</a></h2>
                <p class="mt-4 max-w-3xl">Les extensions distribuées sont découvertes sous <code>services/&lt;id&gt;/</code>. Elles utilisent leur propre namespace, provider et manifeste <code>service.json</code>. Elles restent désactivées jusqu’à leur activation explicite dans <code>storage/framework/services.json</code>.</p>
                <div class="<?= $tableWrap ?> mt-6">
                    <div class="overflow-x-auto [scrollbar-width:thin] <?= $focusW ?>" role="region" tabindex="0" aria-label="Commandes de gestion des services indépendants">
                        <table class="w-full min-w-[34rem] text-left text-sm">
                            <thead class="<?= $thead ?>">
                                <tr><th scope="col" class="px-5 py-3 font-bold">Commande</th><th scope="col" class="px-5 py-3 font-bold">Action</th></tr>
                            </thead>
                            <tbody class="<?= $tbody ?>">
                                <tr class="<?= $tr ?>"><td class="px-5 py-3.5"><code>service:sync</code></td><td class="px-5 py-3.5">Actualise le catalogue distant validé.</td></tr>
                                <tr class="<?= $tr ?>"><td class="px-5 py-3.5"><code>service:list</code></td><td class="px-5 py-3.5">Liste les services locaux et les entrées du catalogue.</td></tr>
                                <tr class="<?= $tr ?>"><td class="px-5 py-3.5"><code>service:install</code> / <code>service:update</code></td><td class="px-5 py-3.5">Télécharge et vérifie un paquet, puis l’installe ou le met à niveau.</td></tr>
                                <tr class="<?= $tr ?>"><td class="px-5 py-3.5"><code>service:migrate</code> / <code>service:rollback</code></td><td class="px-5 py-3.5">Exécute ou annule les migrations du service.</td></tr>
                                <tr class="<?= $tr ?>"><td class="px-5 py-3.5"><code>service:enable</code> / <code>service:disable</code></td><td class="px-5 py-3.5">Active ou désactive le démarrage du service.</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div role="note" class="<?= $noteWarn ?> mt-8">
                    <svg class="mt-0.5 h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.008v.008H12v-.008Z" /></svg>
                    <p class="min-w-0"><span class="sr-only">Attention : </span>Les paquets doivent être signés par une clé approuvée dans <code>config/service_registry.php</code>. Un service activé exécute du PHP dans le processus principal : n’autorisez que des éditeurs de confiance.</p>
                </div>
            </section>

            <section id="migrations" class="scroll-mt-24">
                <h2 class="<?= $h2 ?>">Migrations et seeders <a href="#migrations" aria-label="Lien vers cette section" class="<?= $anchor ?>">#</a></h2>
                <p class="mt-4 max-w-3xl">Les migrations applicatives et les seeders sont déclarés dans <code>src/App/Migrations/AddMigrationHere.php</code>.</p>
                <ol class="mt-6 space-y-4">
                    <li class="<?= $step ?>"><span class="<?= $stepNum ?>">1</span><span class="min-w-0 break-words">Créez la classe de migration dans <code>src/App/Migrations/</code>.</span></li>
                    <li class="<?= $step ?>"><span class="<?= $stepNum ?>">2</span><span class="min-w-0 break-words">Ajoutez-la au tableau <code>$migrations</code> en respectant l’ordre des dépendances de clés étrangères.</span></li>
                    <li class="<?= $step ?>"><span class="<?= $stepNum ?>">3</span><span class="min-w-0 break-words">Prévoyez le retour arrière lorsque c’est possible.</span></li>
                    <li class="<?= $step ?>"><span class="<?= $stepNum ?>">4</span><span class="min-w-0 break-words">Ajoutez et déclarez un seeder dans <code>src/App/Seeders/</code> si des données initiales sont nécessaires.</span></li>
                    <li class="<?= $step ?>"><span class="<?= $stepNum ?>">5</span><span class="min-w-0 break-words">Testez la migration et son retour arrière sur une base locale jetable.</span></li>
                </ol>
                <div role="note" class="<?= $noteInfo ?> mt-8">
                    <svg class="mt-0.5 h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m11.25 11.25.041-.02a.75.75 0 0 1 1.063.852l-.708 2.836a.75.75 0 0 0 1.063.853l.041-.021M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9-3.75h.008v.008H12V8.25Z" /></svg>
                    <p class="min-w-0"><span class="sr-only">Information : </span>Le script <code>bin/console</code> fournit les commandes d’installation, de maintenance, de renouvellement des identifiants console et de gestion des services indépendants. Listez-les avec <code>php bin/console list</code>.</p>
                </div>
            </section>

            <section id="securite" class="scroll-mt-24">
                <h2 class="<?= $h2 ?>">Sécurité et vérifications <a href="#securite" aria-label="Lien vers cette section" class="<?= $anchor ?>">#</a></h2>
                <ul class="mt-6 space-y-4">
                    <li class="<?= $step ?>"><span class="<?= $check ?>"><svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" /></svg></span><span class="min-w-0 break-words">Validez les entrées et utilisez le query builder avec des paramètres liés.</span></li>
                    <li class="<?= $step ?>"><span class="<?= $check ?>"><svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" /></svg></span><span class="min-w-0 break-words">Protégez les mutations avec CSRF et vérifiez les permissions côté serveur.</span></li>
                    <li class="<?= $step ?>"><span class="<?= $check ?>"><svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" /></svg></span><span class="min-w-0 break-words">Ne stockez aucun secret dans le code ou les exemples de documentation.</span></li>
                    <li class="<?= $step ?>"><span class="<?= $check ?>"><svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" /></svg></span><span class="min-w-0 break-words">Évitez d’écrire mots de passe, jetons ou données personnelles dans les journaux.</span></li>
                    <li class="<?= $step ?>"><span class="<?= $check ?>"><svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" /></svg></span><span class="min-w-0 break-words">Avant livraison, testez le parcours modifié, les refus d’accès et les entrées invalides.</span></li>
                </ul>
                <div role="note" class="<?= $noteWarn ?> mt-8">
                    <svg class="mt-0.5 h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.008v.008H12v-.008Z" /></svg>
                    <p class="min-w-0"><span class="font-extrabold"><span class="sr-only">Attention : </span></span>Le dépôt ne déclare pas de script de tests PHP dans <code>package.json</code>. Précisez les tests manuels ou automatisés réellement exécutés.</p>
                </div>
            </section>
        </article>

        <aside class="order-first lg:order-last lg:sticky lg:top-24 lg:self-start">
            <nav class="<?= $panelSm ?>" aria-label="Sur cette page">
                <p class="text-xl font-extrabold [font-stretch:80%]">Sur cette page</p>
                <ul class="mt-4 space-y-0.5 border-l border-[#10302c]/25 text-sm dark:border-[#cfe8dc]/25">
                    <li><a data-toc href="#environnement" class="<?= $tocLink ?>">Environnement</a></li>
                    <li><a data-toc href="#architecture" class="<?= $tocLink ?>">Architecture</a></li>
                    <li><a data-toc href="#requete" class="<?= $tocLink ?>">Cycle d’une requête</a></li>
                    <li><a data-toc href="#routes" class="<?= $tocLink ?>">Ajouter une page</a></li>
                    <li><a data-toc href="#services" class="<?= $tocLink ?>">Services indépendants</a></li>
                    <li><a data-toc href="#migrations" class="<?= $tocLink ?>">Migrations</a></li>
                    <li><a data-toc href="#securite" class="<?= $tocLink ?>">Sécurité</a></li>
                </ul>
                <a href="<?= htmlspecialchars($documentationBase . '/application', ENT_QUOTES, 'UTF-8') ?>" class="<?= $sideLink ?>">Guide de l’application <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" /></svg></a>
            </nav>
        </aside>
    </div>
</div>
</main>
@include('partials.documentation-scrollspy')
@endsection