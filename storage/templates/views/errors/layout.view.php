@extends('layouts.app')
@section('content')
 

@php
    $tones = [
        'indigo' => 'text-indigo-600 dark:text-indigo-400',
        'red'    => 'text-red-600 dark:text-red-400',
        'amber'  => 'text-amber-600 dark:text-amber-400',
        'sky'    => 'text-sky-600 dark:text-sky-400',
    ];
    $tone    = $tones[trim($__env->yieldContent('tone', 'indigo'))] ?? $tones['indigo'];
    $name    = $appName ?? config('app.name', 'App');
    $initial = mb_strtoupper(mb_substr($name, 0, 1));
@endphp

<div class="min-h-screen flex flex-col bg-white text-gray-900 dark:bg-gray-950 dark:text-gray-100">

    <header class="border-b border-gray-200 dark:border-gray-800">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between">
            <a href="{{ url('/') }}" class="flex items-center gap-2 rounded-lg focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-indigo-600 dark:focus-visible:outline-indigo-400">
                <span class="h-8 w-8 rounded-lg bg-indigo-600 flex items-center justify-center text-white font-bold text-sm">{{ $initial }}</span>
                <span class="font-semibold">{{ $name }}</span>
            </a>
            @include('layouts.theme-toggle')
        </div>
    </header>

    <main class="flex-1 flex items-center px-4 sm:px-6 lg:px-8 py-16">
        <div class="mx-auto w-full max-w-5xl grid grid-cols-1 md:grid-cols-[auto_1fr] items-center gap-x-16 gap-y-6">

            <p aria-hidden="true" class="text-8xl sm:text-9xl font-black leading-none tracking-tighter tabular-nums select-none {{ $tone }}">
                @yield('code')
            </p>

            <div class="max-w-md">
                <p class="sr-only">Erreur @yield('code')</p>
                <h1 class="text-2xl sm:text-3xl font-bold tracking-tight text-balance">@yield('title')</h1>
                <p class="mt-3 text-base leading-relaxed text-gray-600 dark:text-gray-400">@yield('message')</p>

                @if(!empty($requestId))
                    <p class="mt-4 inline-block rounded-md bg-gray-100 dark:bg-gray-900 px-2.5 py-1 text-xs font-mono text-gray-500 dark:text-gray-400">
                        Réf : {{ $requestId }}
                    </p>
                @endif

                <div class="mt-8 flex flex-col sm:flex-row gap-3">
                    <a href="{{ url('/') }}"
                       class="inline-flex items-center justify-center rounded-lg bg-indigo-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500 transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600 dark:focus-visible:outline-indigo-400">
                        Retour à l'accueil
                    </a>

                    @if(trim($__env->yieldContent('reload')))
                        <button type="button" onclick="window.location.reload()"
                                class="inline-flex items-center justify-center rounded-lg border border-gray-300 dark:border-gray-700 px-5 py-2.5 text-sm font-semibold text-gray-700 dark:text-gray-200 hover:bg-gray-100 dark:hover:bg-gray-800 transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600 dark:focus-visible:outline-indigo-400">
                            Réessayer
                        </button>
                    @else
                        <button type="button" onclick="history.length > 1 ? history.back() : (window.location.href = '{{ url('/') }}')"
                                class="inline-flex items-center justify-center rounded-lg border border-gray-300 dark:border-gray-700 px-5 py-2.5 text-sm font-semibold text-gray-700 dark:text-gray-200 hover:bg-gray-100 dark:hover:bg-gray-800 transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600 dark:focus-visible:outline-indigo-400">
                            Page précédente
                        </button>
                    @endif
                </div>

                @yield('extra')
            </div>
        </div>
    </main>

</div>
@endsection
