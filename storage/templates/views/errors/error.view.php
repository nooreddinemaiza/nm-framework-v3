@extends('layouts.error')
@section('content')
 
<div class="min-h-screen flex flex-col bg-white text-gray-900 dark:bg-gray-950 dark:text-gray-100">

    @include('errors.partials.header')

    <main class="flex-1 flex items-center px-4 sm:px-6 lg:px-8 py-16">
        <div class="mx-auto w-full max-w-5xl grid grid-cols-1 md:grid-cols-[auto_1fr] items-center gap-x-16 gap-y-6">

            <p aria-hidden="true" class="text-8xl sm:text-9xl font-black leading-none tracking-tighter tabular-nums select-none text-red-600 dark:text-red-400">{{ $statusCode ?? 500 }}</p>

            <div class="max-w-md">
                <p class="sr-only">Erreur {{ $statusCode ?? 500 }}</p>
                <h1 class="text-2xl sm:text-3xl font-bold tracking-tight text-gray-900 dark:text-white">
                    {{ $title ?? 'Une erreur est survenue' }}
                </h1>
                <p class="mt-3 text-base leading-relaxed text-gray-600 dark:text-gray-400">
                    {{ $message ?? "Le serveur a rencontré un problème inattendu. Réessayez dans quelques instants." }}
                </p>

                @if(!empty($requestId))
                <p class="mt-4 inline-block rounded-md bg-gray-100 dark:bg-gray-900 px-2.5 py-1 text-xs font-mono text-gray-500 dark:text-gray-400">
                    Réf : {{ $requestId }}
                </p>
                @endif

                <div class="mt-8 flex flex-col sm:flex-row gap-3">
                    <a href="{{ $URL ?? '/'}}" class="inline-flex items-center justify-center rounded-lg px-5 py-2.5 text-sm font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600 dark:focus-visible:outline-indigo-400 bg-indigo-600 text-white shadow-sm hover:bg-indigo-500">
                        Retour à l'accueil
                    </a>
                    <button type="button" onclick="window.location.reload()"
                            class="inline-flex items-center justify-center rounded-lg px-5 py-2.5 text-sm font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600 dark:focus-visible:outline-indigo-400 border border-gray-300 dark:border-gray-700 text-gray-700 dark:text-gray-200 hover:bg-gray-100 dark:hover:bg-gray-800">
                        Réessayer
                    </button>
                </div>

                <p class="mt-8 text-sm text-gray-500 dark:text-gray-400">
                    Le problème persiste ? <a href="/support" class="font-medium text-indigo-600 dark:text-indigo-400 hover:underline">Contactez le support</a>.
                </p>
            </div>
        </div>
    </main>

</div>

@endsection