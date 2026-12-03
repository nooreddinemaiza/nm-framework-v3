<?php
$slot = $slot ?? null;
$variant = $variant ?? 'default';

// Échappement centralisé pour les attributs bruts
$e = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

$containerClasses = [
    'default' => 'bg-white border border-slate-200 shadow-sm dark:bg-slate-800 dark:border-slate-700',
    'flat' => 'bg-slate-50 dark:bg-slate-800/60',
];
$containerClass = $containerClasses[$variant] ?? $containerClasses['default'];
// Header : soit un <x-slot:header>...</x-slot:header> explicite, soit un
// simple $title passé en prop. On garde la même logique hasSlot()/getSlot()
// que le composant container, déjà injectées par Component::render().
$hasHeader = $hasSlot('header') || $title;
$headerContent = $hasSlot('header') ? $getSlot('header') : null;
$hasFooter = $hasSlot('footer');
$footerContent = $hasSlot('footer') ? $getSlot('footer') : null;

?>
<div class="mb-2 rounded-xl overflow-hidden {{ $containerClass }} {{ $class }}"
    @foreach ($attributes ?? [] as $attrName=> $attrValue)
    {{ $attrName }}="{{ $e($attrValue) }}"
    @endforeach
    {{ ($xData ?? '') ? "x-data=" . $xData : "" }}
    >
    @if ($hasHeader)
    <div class="flex items-center justify-between gap-4 px-5 py-4 border-b border-slate-200 dark:border-slate-700">
        @if($headerContent)
        {!! $headerContent !!}
        @else
        <div>
            <div class="text-base font-semibold text-slate-800 dark:text-slate-100">{{ $title }}</div>
            @if ($subtitle !== '')
            <div class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">{{ $subtitle }}</div>
            @endif
        </div>
        @endif
        @if (isset($headerAction))
        <div class="flex-shrink-0">
            {!! $headerAction !!}
        </div>
        @endif
    </div>
    @endif

    <div class="p-5">
        @if($components)
        @foreach(is_array($components) ? $components : [$components ] as $component)
        <div class="my-1">
            {!! $component !!}
        </div>
        @endforeach
        @else
        {!! $content ?? $body ?? $slot ?? '' !!}
        @endif
    </div>
    @if($headerContent)
        <div class="px-5 py-3 border-t border-slate-200 bg-slate-50/60 dark:border-slate-700 dark:bg-slate-900/30">
            {!! $footerContent !!}
        </div>
    @endif
</div>