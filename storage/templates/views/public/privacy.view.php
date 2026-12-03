@extends('layouts.app')
@section('content')
@include('partials.site-nav', ['active' => 'privacy'])
<main class="mx-auto min-h-[70vh] max-w-4xl px-6 py-16">
    <p class="text-sm font-semibold uppercase tracking-[0.2em] text-indigo-600 dark:text-indigo-400">Informations légales</p>
    <h1 class="mt-3 text-4xl font-bold tracking-tight text-gray-950 dark:text-white">Politique de confidentialité</h1>
    <div class="mt-8 space-y-8 rounded-2xl border border-gray-200 bg-white p-8 leading-7 text-gray-700 shadow-sm dark:border-gray-800 dark:bg-gray-900 dark:text-gray-300">
        <section>
            <h2 class="text-xl font-semibold text-gray-950 dark:text-white">Données collectées</h2>
            <p class="mt-2">L’application collecte uniquement les données nécessaires aux comptes, aux groupes, aux commandes et aux réglages demandés par ses services.</p>
        </section>
        <section>
            <h2 class="text-xl font-semibold text-gray-950 dark:text-white">Utilisation et conservation</h2>
            <p class="mt-2">Les données servent à fournir les fonctionnalités activées, sécuriser les sessions et répondre aux obligations de fonctionnement. Elles ne sont pas revendues.</p>
        </section>
        <section>
            <h2 class="text-xl font-semibold text-gray-950 dark:text-white">Vos choix</h2>
            <p class="mt-2">Pour accéder, corriger ou supprimer des données personnelles, contactez l’administrateur de l’application via les moyens indiqués par celle-ci.</p>
        </section>
    </div>
</main>
@endsection
