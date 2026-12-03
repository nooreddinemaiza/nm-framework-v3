<?php
$method = strtoupper($method ?? 'POST');
$action = $action ?? '';
$csrf = $csrf ?? '';
$csrfToken = $csrfToken ?? '';
$id = $id ?? 'form_' . uniqid();
$class = $class ?? '';
$title = $title ?? null;

$fluid = $fluid ?? false;
$size = $size ?? 'xl';
$bordered = $bordered ?? false;
$padded = $padded ?? true;
$stickyHeader = $stickyHeader ?? false;
$stickyFooter = $stickyFooter ?? false;

if (!empty($components) && !is_array($components)) {
    $components = [$components];
}
$components = $components ?? [];

$sizeClass = match ($size) {
    'sm' => 'container-sm',
    'md' => 'container-md',
    'lg' => 'container-lg',
    'xl' => 'container-xl',
    'xxl' => 'container-xxl',
    default => 'container',
};

$containerClass = $containerClass ?? $fluid ? 'container-fluid' : $sizeClass;

// Header : soit un <x-slot:header>...</x-slot:header> explicite, soit un
// simple $title passé en prop. On garde la même logique hasSlot()/getSlot()
// que le composant container, déjà injectées par Component::render().
$hasHeader = $hasSlot('header') || $title;
$headerContent = $hasSlot('header') ? $getSlot('header') : null;

// Footer : <x-slot:footer>...</x-slot:footer>, typiquement les boutons
// submit/cancel. On le place volontairement À L'INTÉRIEUR du <form> pour
// que le bouton submit reste fonctionnel.
$hasFooter = $hasSlot('footer');
$footerContent = $hasFooter ? $getSlot('footer') : '';

$bodyPaddingClass = $padded ? 'px-6 py-4' : '';
$borderClass = $bordered ? 'border border-gray-200 dark:border-gray-700' : '';
$containerClass = "$containerClass bg-white dark:bg-gray-900 shadow-lg dark:shadow-black/30 overflow-hidden $borderClass";
?>

<div class="{{ $containerClass }}">
    <form method="{{ $method === 'GET' ? 'GET' : 'POST' }}" {{ $action ? "action=$action" : "" }} {{ $enctype
        ? "enctype=$enctype" : "" }} id="{{ $id }}" class="form {{ $class }}" @foreach ($attributes ?? [] as $key=>
        $value){{ $key }}="{{ $value }}" @endforeach >
        @if ($method !== 'GET' && $method !== 'POST')
        <input type="hidden" name="_method" value="{{ $method }}">
        @endif

        @if ($csrf && !empty($csrfToken))
        <input type="hidden" name="{{ $csrf }}" value="{{ $csrfToken }}">
        @endif

        @if($hasHeader)
        <div
            class="{{ $stickyHeader ? 'sticky top-0 z-20 bg-white dark:bg-gray-900' : '' }} border-b border-gray-200 dark:border-gray-700 px-6 py-4">
            @if($headerContent)
            {!! $headerContent !!}
            @elseif($title)
            <span class="text-gray-800 dark:text-gray-100 text-lg font-semibold">{{ $title }}</span>
            @endif
        </div>
        @endif

        <div class="{{ $bodyPaddingClass }}">
            @foreach($components as $component)
            {!! $component !!}
            @endforeach
        </div>

        @if($hasFooter)
        <div
            class="{{ $stickyFooter ? 'sticky bottom-0 z-20' : '' }} border-t border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-800/60 px-6 py-3">
            {!! $footerContent !!}
        </div>
        @endif
    </form>
</div>