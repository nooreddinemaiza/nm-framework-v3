@extends('layouts.error')
@section('content')
<script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>
<div class="min-h-screen flex flex-col">

    <header class="border-b border-gray-200 dark:border-gray-800">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between">
            <div class="flex items-center gap-2">
                <div class="h-8 w-8 rounded-lg bg-indigo-600 flex items-center justify-center text-white font-bold text-sm">A</div>
                <span class="font-semibold text-gray-900 dark:text-white">{{ $appName ?? 'App' }}</span>
            </div>
            @include('layouts.theme-toggle')
        </div>
    </header>

    <main class="flex-1 flex items-center justify-center px-4 py-16">
        <div class="max-w-lg w-full text-center">

            <p class="text-7xl sm:text-8xl font-bold text-indigo-600 dark:text-indigo-400">405</p>

            <h1 class="mt-4 text-2xl sm:text-3xl font-bold text-gray-900 dark:text-white">
                Méthode HTTP non autorisée
            </h1>
            <p class="mt-4 text-base text-gray-600 dark:text-gray-400">
                {{ $message ?? "La Méthode HTTP que vous utilisez n'est pas supportée pour cette requête!" }}
            </p>

            <div class="mt-10 flex flex-col sm:flex-row items-center justify-center gap-3">
                <a href="/" class="w-full sm:w-auto inline-flex items-center justify-center rounded-lg bg-indigo-600 px-6 py-2.5 text-sm font-semibold text-white hover:bg-indigo-500 shadow-sm transition-colors">
                    Retour à l'accueil
                </a>
                <a href="javascript:history.back()" class="w-full sm:w-auto inline-flex items-center justify-center rounded-lg border border-gray-300 dark:border-gray-700 px-6 py-2.5 text-sm font-semibold text-gray-700 dark:text-gray-200 hover:bg-gray-100 dark:hover:bg-gray-800 transition-colors">
                    Page précédente
                </a>
            </div>

        </div>
    </main>

</div>

@endsection