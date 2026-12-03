@extends('layouts.app')
@section('content')
@include('partials.site-nav', ['active' => 'terms'])
<main class="mx-auto min-h-[70vh] max-w-4xl px-6 py-16">
    <p class="text-sm font-semibold uppercase tracking-[0.2em] text-indigo-600 dark:text-indigo-400">Informations légales</p>
    <h1 class="mt-3 text-4xl font-bold tracking-tight text-gray-950 dark:text-white">Conditions d’utilisation</h1>
    <div class="mt-8 space-y-8 rounded-2xl border border-gray-200 bg-white p-8 leading-7 text-gray-700 shadow-sm dark:border-gray-800 dark:bg-gray-900 dark:text-gray-300">
        <section>
            <h2 class="text-xl font-semibold text-gray-950 dark:text-white">Accès au service</h2>
            <p class="mt-2">L’utilisation de l’application suppose le respect des règles définies par son administrateur et des droits accordés à chaque compte.</p>
        </section>
        <section>
            <h2 class="text-xl font-semibold text-gray-950 dark:text-white">Responsabilités</h2>
            <p class="mt-2">Vous êtes responsable des informations saisies et de la confidentialité de vos identifiants. L’administrateur doit maintenir une installation sûre et à jour.</p>
        </section>
        <section>
            <h2 class="text-xl font-semibold text-gray-950 dark:text-white">Évolution du service</h2>
            <p class="mt-2">Les fonctionnalités peuvent évoluer selon les modules installés et les paramètres choisis par l’administrateur.</p>
        </section>
    </div>
</main>
@endsection
