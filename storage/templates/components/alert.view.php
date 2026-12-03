<?php
$variant = in_array($variant ?? 'info', ['info', 'success', 'warning', 'danger'], true) ? $variant : 'info';
$appearance = in_array($appearance ?? 'soft', ['soft', 'solid', 'outline'], true) ? $appearance : 'soft';
$title = $title ?? '';
$message = $message ?? '';
$dismissible = $dismissible ?? true;
$autoDismiss = $autoDismiss ?? null;
$icon = $icon ?? true;

// Classes Tailwind écrites en toutes lettres par variante/apparence
// (pas de "bg-{$color}-50" dynamique) pour rester détectables par le
// scanner de contenu de Tailwind.
$palette = [
    'info' => [
        'soft' => ['container' => 'bg-blue-50 border border-blue-200 text-blue-800 dark:bg-blue-500/10 dark:border-blue-500/20 dark:text-blue-300', 'icon' => 'text-blue-500 dark:text-blue-400', 'close' => 'text-blue-500 hover:bg-blue-100 dark:text-blue-400 dark:hover:bg-blue-500/20'],
        'solid' => ['container' => 'bg-blue-600 border border-transparent text-white dark:bg-blue-500', 'icon' => 'text-white', 'close' => 'text-white hover:bg-white/10'],
        'outline' => ['container' => 'bg-transparent border border-blue-300 text-blue-700 dark:border-blue-700 dark:text-blue-300', 'icon' => 'text-blue-500 dark:text-blue-400', 'close' => 'text-blue-500 hover:bg-blue-50 dark:text-blue-400 dark:hover:bg-blue-500/10'],
    ],
    'success' => [
        'soft' => ['container' => 'bg-emerald-50 border border-emerald-200 text-emerald-800 dark:bg-emerald-500/10 dark:border-emerald-500/20 dark:text-emerald-300', 'icon' => 'text-emerald-500 dark:text-emerald-400', 'close' => 'text-emerald-500 hover:bg-emerald-100 dark:text-emerald-400 dark:hover:bg-emerald-500/20'],
        'solid' => ['container' => 'bg-emerald-600 border border-transparent text-white dark:bg-emerald-500', 'icon' => 'text-white', 'close' => 'text-white hover:bg-white/10'],
        'outline' => ['container' => 'bg-transparent border border-emerald-300 text-emerald-700 dark:border-emerald-700 dark:text-emerald-300', 'icon' => 'text-emerald-500 dark:text-emerald-400', 'close' => 'text-emerald-500 hover:bg-emerald-50 dark:text-emerald-400 dark:hover:bg-emerald-500/10'],
    ],
    'warning' => [
        'soft' => ['container' => 'bg-amber-50 border border-amber-200 text-amber-800 dark:bg-amber-500/10 dark:border-amber-500/20 dark:text-amber-300', 'icon' => 'text-amber-500 dark:text-amber-400', 'close' => 'text-amber-500 hover:bg-amber-100 dark:text-amber-400 dark:hover:bg-amber-500/20'],
        'solid' => ['container' => 'bg-amber-500 border border-transparent text-white dark:bg-amber-500', 'icon' => 'text-white', 'close' => 'text-white hover:bg-white/10'],
        'outline' => ['container' => 'bg-transparent border border-amber-300 text-amber-700 dark:border-amber-700 dark:text-amber-300', 'icon' => 'text-amber-500 dark:text-amber-400', 'close' => 'text-amber-500 hover:bg-amber-50 dark:text-amber-400 dark:hover:bg-amber-500/10'],
    ],
    'danger' => [
        'soft' => ['container' => 'bg-red-50 border border-red-200 text-red-800 dark:bg-red-500/10 dark:border-red-500/20 dark:text-red-300', 'icon' => 'text-red-500 dark:text-red-400', 'close' => 'text-red-500 hover:bg-red-100 dark:text-red-400 dark:hover:bg-red-500/20'],
        'solid' => ['container' => 'bg-red-600 border border-transparent text-white dark:bg-red-500', 'icon' => 'text-white', 'close' => 'text-white hover:bg-white/10'],
        'outline' => ['container' => 'bg-transparent border border-red-300 text-red-700 dark:border-red-700 dark:text-red-300', 'icon' => 'text-red-500 dark:text-red-400', 'close' => 'text-red-500 hover:bg-red-50 dark:text-red-400 dark:hover:bg-red-500/10'],
    ],
];
$colors = $palette[$variant][$appearance] ?? $palette['info']['soft'];

$icons = [
    'info' => '<path stroke-linecap="round" stroke-linejoin="round" d="M11.25 11.25l.041-.02a.75.75 0 011.063.852l-.708 2.836a.75.75 0 001.063.853l.041-.021M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-9-3.75h.008v.008H12V8.25z" />',
    'success' => '<path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />',
    'warning' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />',
    'danger' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z" />',
];

// Icône : <x-slot:icon> prioritaire, sinon prop string (HTML custom),
// sinon icône par défaut du variant si icon !== false.
$iconContent = match (true) {
    $hasSlot('icon') => $getSlot('icon'),
    is_string($icon) && $icon !== '' => $icon,
    $icon !== false => '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="h-5 w-5">' . ($icons[$variant] ?? $icons['info']) . '</svg>',
    default => null,
};

// Titre : <x-slot:title> prioritaire, sinon prop 'title'.
$titleContent = $hasSlot('title') ? $getSlot('title') : $title;

// Message et contenu enfant sont DEUX canaux indépendants qui
// s'affichent ENSEMBLE (comme dans la version d'origine), jamais l'un
// à la place de l'autre : 'message' (ou <x-slot:message>) porte le
// texte descriptif, le slot par défaut / <x-slot:components> porte un
// contenu additionnel (formulaire, bouton...) affiché juste après.
$messageContent = match (true) {
    $hasSlot('message') => $getSlot('message'),
    is_array($message) && $message !== [] => $message,
    !is_array($message) && trim((string) $message) !== '' => $message,
    default => null,
};

// <x-slot:components> reste le nom historique ; le slot par défaut
// (contenu placé directement entre <x-alert>...</x-alert>) est
// équivalent — on prend le premier des deux qui est renseigné.
$extraContent = $hasSlot('slot') ? $getSlot('slot') : ($hasSlot('components') ? $getSlot('components') : null);

$hasBody = $messageContent !== null || $extraContent !== null;

// Les variantes "danger"/"warning" interrompent un lecteur d'écran
// (assertive), les autres attendent une pause naturelle (polite).
$ariaLive = in_array($variant, ['danger', 'warning'], true) ? 'assertive' : 'polite';
?>

<div x-data="{ visible: true }" x-show="visible" x-transition:enter="transition ease-out duration-200"
    x-transition:enter-start="opacity-0 -translate-y-1" x-transition:enter-end="opacity-100 translate-y-0"
    x-transition:leave="transition ease-in duration-150" x-transition:leave-start="opacity-100"
    x-transition:leave-end="opacity-0" @if ($autoDismiss)
    x-init="setTimeout(() => visible = false, {{ (int) $autoDismiss }})" @endif role="alert" aria-live="{{ $ariaLive }}"
    class="flex items-start gap-3 rounded-lg px-4 py-3 my-2 {{ $colors['container'] }} {{ $class ?? '' }}" 
    @foreach ($attributes ?? [] as $key=> $value)
    {{ $key }}="{{ $value }}"
    @endforeach
    >
    @if ($iconContent !== null)
    <span class="mt-0.5 flex-shrink-0 {{ $colors['icon'] }}">
        {!! $iconContent !!}
    </span>
    @endif

    <div class="min-w-0 flex-1">
        @if ($titleContent !== '')
        <p class="font-semibold leading-snug">{!! $titleContent !!}</p>
        @endif

        @if ($hasBody)
        <div class="text-sm leading-snug {{ $titleContent !== '' ? 'mt-1' : '' }}">
            @if ($messageContent !== null)
            @if (is_array($messageContent))
            @foreach ($messageContent as $line)
            <p>{!! $line !!}</p>
            @endforeach
            @else
            <p>{!! $messageContent !!}</p>
            @endif
            @endif

            @if ($extraContent !== null)
            <div class="{{ $messageContent !== null ? 'mt-2' : '' }}">
                {!! $extraContent !!}
            </div>
            @endif
        </div>
        @endif

        @if ($hasSlot('actions'))
        <div class="mt-2 flex flex-wrap items-center gap-2">
            {!! $getSlot('actions') !!}
        </div>
        @endif
    </div>

    @if ($dismissible)
    <button type="button" @click="visible = false"
        class="flex-shrink-0 rounded-md p-1 opacity-70 transition-opacity hover:opacity-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-1 {{ $colors['close'] }}"
        aria-label="Fermer">
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4">
            <path
                d="M6.28 5.22a.75.75 0 00-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 101.06 1.06L10 11.06l3.72 3.72a.75.75 0 101.06-1.06L11.06 10l3.72-3.72a.75.75 0 00-1.06-1.06L10 8.94 6.28 5.22z" />
        </svg>
    </button>
    @endif
</div>