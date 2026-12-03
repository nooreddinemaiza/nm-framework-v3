@extends('layouts.error')
@section('content')
<div x-data="{ tab: 'trace', copied: false, hideVendor: true }"
     class="min-h-screen bg-gray-50 text-gray-900 dark:bg-gray-950 dark:text-gray-100">

    <!-- Bandeau environnement -->
    <div class="bg-red-600 text-white text-sm font-medium text-center py-2 px-4">
        Mode débogage actif : ne l'exposez pas en production.
    </div>

    <header class="border-b border-gray-200 dark:border-gray-800 bg-white dark:bg-gray-900">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-6 flex items-start justify-between gap-4">
            <div class="min-w-0">
                <p class="text-sm font-semibold text-red-600 dark:text-red-400 break-all">
                    {{ $exceptionClass ?? 'Exception' }} <span class="font-normal text-gray-500 dark:text-gray-400">(HTTP {{ $code ?? 500 }})</span>
                </p>
                <h1 class="mt-2 text-xl sm:text-2xl font-bold break-words">{{ $message ?? 'Une erreur est survenue' }}</h1>
                <p class="mt-2 text-sm font-mono text-gray-500 dark:text-gray-400 break-all">
                    {{ $file ?? 'fichier inconnu' }}:{{ $line ?? '0' }}
                </p>
            </div>
            @include('layouts.theme-toggle')
        </div>
    </header>

    <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-8 grid grid-cols-1 lg:grid-cols-3 gap-6">

        <!-- Colonne principale -->
        <div class="lg:col-span-2 min-w-0">
            <div class="rounded-xl border border-gray-200 dark:border-gray-800 bg-white dark:bg-gray-900 overflow-hidden">

                <!-- Onglets -->
                <div class="flex items-center justify-between border-b border-gray-200 dark:border-gray-800 pr-4">
                    <div class="flex">
                        <button type="button" @click="tab = 'trace'"
                            :class="tab === 'trace' ? 'border-red-600 text-red-600 dark:border-red-400 dark:text-red-400' : 'border-transparent text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200'"
                            class="px-4 py-3 -mb-px text-sm font-medium border-b-2 transition-colors">
                            Pile d'appels
                        </button>
                        <button type="button" @click="tab = 'source'"
                            :class="tab === 'source' ? 'border-red-600 text-red-600 dark:border-red-400 dark:text-red-400' : 'border-transparent text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200'"
                            class="px-4 py-3 -mb-px text-sm font-medium border-b-2 transition-colors">
                            Code source
                        </button>
                        <button type="button" @click="tab = 'request'"
                            :class="tab === 'request' ? 'border-red-600 text-red-600 dark:border-red-400 dark:text-red-400' : 'border-transparent text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200'"
                            class="px-4 py-3 -mb-px text-sm font-medium border-b-2 transition-colors">
                            Requête
                        </button>
                    </div>
                    <label x-show="tab === 'trace'" class="hidden sm:flex items-center gap-2 text-xs text-gray-500 dark:text-gray-400 cursor-pointer select-none">
                        <input type="checkbox" x-model="hideVendor" class="accent-red-600">
                        Masquer vendor
                    </label>
                </div>

                <!-- Pile d'appels -->
                <div x-show="tab === 'trace'" class="divide-y divide-gray-100 dark:divide-gray-800 max-h-[36rem] overflow-y-auto">
                    @foreach($trace ?? [] as $index => $frame)
                    <div x-show="!hideVendor || {{ str_contains($frame['file'] ?? '', 'vendor') ? 'false' : 'true' }}"
                         class="flex items-start gap-3 px-4 py-3 text-sm {{ $index === 0 ? 'bg-red-50 dark:bg-red-500/10' : '' }} {{ str_contains($frame['file'] ?? '', 'vendor') ? 'text-gray-500' : 'text-gray-900 dark:text-gray-100' }}">
                        <span class="mt-0.5 h-6 min-w-6 px-1.5 rounded-full bg-gray-100 dark:bg-gray-800 text-gray-500 dark:text-gray-400 text-xs font-mono flex items-center justify-center">{{ $index }}</span>
                        <div class="min-w-0">
                            <p class="font-mono break-all">{{ ($frame['class'] ?? '') . ($frame['type'] ?? '') . ($frame['function'] ?? '?') }}()</p>
                            <p class="mt-0.5 text-xs font-mono text-gray-500 dark:text-gray-400 break-all">{{ $frame['file'] ?? 'interne' }}:{{ $frame['line'] ?? '0' }}</p>
                        </div>
                    </div>
                    @endforeach

                    @if(empty($trace))
                    <p class="px-4 py-10 text-center text-sm text-gray-500 dark:text-gray-400">Aucune trace disponible.</p>
                    @endif
                </div>

                <!-- Code source : $sourceSnippet contient du HTML déjà généré (numéros de ligne) ; le code doit y être échappé côté serveur -->
                <div x-show="tab === 'source'" x-cloak class="p-4">
                    <pre class="rounded-lg bg-gray-900 dark:bg-black text-gray-100 text-xs leading-relaxed p-4 overflow-x-auto [&_.line-number]:inline-block [&_.line-number]:w-10 [&_.line-number]:pr-3 [&_.line-number]:text-right [&_.line-number]:text-gray-500 [&_.line-number]:select-none"><code>{!! $sourceSnippet ?? '// code source indisponible' !!}</code></pre>
                </div>

                <!-- Requête -->
                <div x-show="tab === 'request'" x-cloak class="p-4">
                    <dl class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
                        <div>
                            <dt class="text-gray-500 dark:text-gray-400">Méthode</dt>
                            <dd class="mt-0.5 font-mono">{{ $method ?? 'GET' }}</dd>
                        </div>
                        <div class="min-w-0">
                            <dt class="text-gray-500 dark:text-gray-400">URL</dt>
                            <dd class="mt-0.5 font-mono break-all">{{ $url ?? '/' }}</dd>
                        </div>
                        <div>
                            <dt class="text-gray-500 dark:text-gray-400">IP</dt>
                            <dd class="mt-0.5 font-mono">{{ $ip ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-gray-500 dark:text-gray-400">Heure</dt>
                            <dd class="mt-0.5 font-mono">{{ $timestamp ?? date('Y-m-d H:i:s') }}</dd>
                        </div>
                    </dl>

                    @if(!empty($headers))
                    <h2 class="mt-6 mb-2 text-sm font-semibold">En-têtes</h2>
                    <div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-800">
                        <table class="w-full text-xs font-mono">
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                @foreach($headers as $key => $value)
                                <tr>
                                    <th class="px-3 py-2 text-left font-medium text-gray-500 dark:text-gray-400 whitespace-nowrap align-top">{{ $key }}</th>
                                    <td class="px-3 py-2 break-all">{{ is_array($value) ? implode(', ', $value) : $value }}</td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @endif
                </div>
            </div>
        </div>

        <!-- Sidebar -->
        <div class="space-y-6">

            <div class="rounded-xl border border-gray-200 dark:border-gray-800 bg-white dark:bg-gray-900 p-4">
                <h2 class="text-sm font-semibold mb-3">Environnement</h2>
                <dl class="space-y-2 text-sm">
                    <div class="flex justify-between gap-4">
                        <dt class="text-gray-500 dark:text-gray-400">PHP</dt>
                        <dd class="font-mono">{{ $phpVersion ?? PHP_VERSION }}</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-gray-500 dark:text-gray-400">Environnement</dt>
                        <dd class="font-mono">{{ $environment ?? 'local' }}</dd>
                    </div>
                </dl>
            </div>

            @if(!empty($previous))
            <div class="rounded-xl border border-amber-200 dark:border-amber-900/50 bg-amber-50 dark:bg-amber-500/5 p-4">
                <h2 class="text-sm font-semibold text-amber-800 dark:text-amber-300 mb-2">Exception précédente</h2>
                <p class="text-sm font-mono text-amber-700 dark:text-amber-400 break-words">{{ $previous }}</p>
            </div>
            @endif

            <button type="button"
                @click="navigator.clipboard.writeText({{ json_encode(($exceptionClass ?? '') . ': ' . ($message ?? '') . ' in ' . ($file ?? '') . ':' . ($line ?? '')) }}); copied = true; setTimeout(() => copied = false, 2000)"
                class="w-full inline-flex items-center justify-center rounded-lg border border-gray-300 dark:border-gray-700 bg-white dark:bg-gray-900 px-4 py-2.5 text-sm font-medium text-gray-700 dark:text-gray-200 hover:bg-gray-100 dark:hover:bg-gray-800 transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-600">
                <span x-show="!copied">Copier le résumé</span>
                <span x-show="copied" x-cloak>Copié ✓</span>
            </button>

        </div>
    </div>
</div>

@endsection