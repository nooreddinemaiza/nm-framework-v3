@extends('layouts.error')
@section('content')

<div class="min-h-screen flex flex-col bg-white text-gray-900 dark:bg-gray-950 dark:text-gray-100">

    @include('errors.partials.header')

    <main class="flex-1 flex items-center px-4 sm:px-6 lg:px-8 py-16">
        <div class="mx-auto w-full max-w-5xl grid grid-cols-1 md:grid-cols-[auto_1fr] items-center gap-x-16 gap-y-6">

            <p aria-hidden="true" class="text-8xl sm:text-9xl font-black leading-none tracking-tighter tabular-nums select-none text-sky-600 dark:text-sky-400">{{ $status ?? 503 }}</p>

            <div class="max-w-md">
                <p class="sr-only">Erreur {{ $status ?? 503 }}</p>
                <h1 class="text-2xl sm:text-3xl font-bold tracking-tight text-gray-900 dark:text-white">
                    {{ $title ?? 'Maintenance en cours' }}
                </h1>
                <p class="mt-3 text-base leading-relaxed text-gray-600 dark:text-gray-400">
                    {{ $message ?? "Le service est momentanément indisponible pendant une mise à jour. Revenez dans quelques minutes." }}
                </p>

                @if(!empty($requestId))
                <p class="mt-4 inline-block rounded-md bg-gray-100 dark:bg-gray-900 px-2.5 py-1 text-xs font-mono text-gray-500 dark:text-gray-400">
                    Réf : {{ $requestId }}
                </p>
                @endif

                @if(isset($remaining) && $remaining !== null)
                {{-- Compte à rebours jusqu'à la fin prévue de la maintenance --}}
                <div class="mt-8"
                    aria-live="off"
                    x-data="{
                        deadline: Date.now() + {{ (int) $remaining }} * 1000,
                        left: {{ (int) $remaining }},
                        timer: null,
                        init() {
                            this.tick();
                            this.timer = setInterval(() => this.tick(), 1000);
                        },
                        tick() {
                            this.left = Math.max(0, Math.ceil((this.deadline - Date.now()) / 1000));
                            if (this.left === 0) {
                                clearInterval(this.timer);
                                setTimeout(() => window.location.reload(), 1500);
                            }
                        },
                        pad(n) { return String(n).padStart(2, '0'); },
                        get days() { return Math.floor(this.left / 86400); },
                        get hours() { return Math.floor((this.left % 86400) / 3600); },
                        get minutes() { return Math.floor((this.left % 3600) / 60); },
                        get seconds() { return this.left % 60; },
                        get label() {
                            return (this.days > 0 ? this.days + ' j ' : '')
                                + this.pad(this.hours) + ' h ' + this.pad(this.minutes) + ' min ' + this.pad(this.seconds) + ' s';
                        }
                    }">
                    <p class="text-sm text-gray-500 dark:text-gray-400">Retour du service dans</p>

                    <div x-show="left > 0" class="mt-2 flex items-start gap-3" role="timer" :aria-label="label">
                        <div x-show="days > 0" class="text-center">
                            <p class="min-w-[3.5rem] rounded-lg bg-gray-100 dark:bg-gray-900 px-3 py-2 text-2xl font-bold tabular-nums" x-text="days"></p>
                            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">jours</p>
                        </div>
                        <div class="text-center">
                            <p class="min-w-[3.5rem] rounded-lg bg-gray-100 dark:bg-gray-900 px-3 py-2 text-2xl font-bold tabular-nums" x-text="pad(hours)"></p>
                            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">heures</p>
                        </div>
                        <div class="text-center">
                            <p class="min-w-[3.5rem] rounded-lg bg-gray-100 dark:bg-gray-900 px-3 py-2 text-2xl font-bold tabular-nums" x-text="pad(minutes)"></p>
                            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">minutes</p>
                        </div>
                        <div class="text-center">
                            <p class="min-w-[3.5rem] rounded-lg bg-gray-100 dark:bg-gray-900 px-3 py-2 text-2xl font-bold tabular-nums text-sky-600 dark:text-sky-400" x-text="pad(seconds)"></p>
                            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">secondes</p>
                        </div>
                    </div>

                    <p x-show="left <= 0" x-cloak class="mt-2 text-sm font-medium text-emerald-600 dark:text-emerald-400">
                        Maintenance terminée, rechargement…
                    </p>

                    @if(!empty($endsAt))
                    <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">
                        Fin prévue :
                        <time datetime="{{ gmdate('c', (int) $endsAt) }}"
                            x-text="new Date({{ (int) $endsAt }} * 1000).toLocaleString('fr-FR', { dateStyle: 'medium', timeStyle: 'short' })"></time>
                    </p>
                    @endif
                </div>
                @endif

                <div class="mt-8 flex flex-col sm:flex-row gap-3">
                    <button type="button" onclick="window.location.reload()"
                        class="inline-flex items-center justify-center rounded-lg px-5 py-2.5 text-sm font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600 dark:focus-visible:outline-indigo-400 border border-gray-300 dark:border-gray-700 text-gray-700 dark:text-gray-200 hover:bg-gray-100 dark:hover:bg-gray-800">
                        Réessayer
                    </button>
                </div>

                @if(!isset($remaining) || $remaining === null)
                {{-- Durée indéterminée : on garde le délai de nouvel essai --}}
                @if(($retryAfter ?? 0) > 0)
                <p x-data="{ s: {{ (int) $retryAfter }} }"
                    x-init="setInterval(() => { if (s > 0) s-- }, 1000)"
                    class="mt-6 text-sm text-gray-500 dark:text-gray-400" aria-live="polite">
                    <span x-show="s > 0">Vous pourrez réessayer dans <span x-text="s" class="font-medium tabular-nums text-gray-900 dark:text-gray-100"></span> s.</span>
                    <span x-show="s <= 0" x-cloak>Vous pouvez réessayer maintenant.</span>
                </p>
                @endif
                @endif
            </div>
        </div>
    </main>

</div>

@endsection