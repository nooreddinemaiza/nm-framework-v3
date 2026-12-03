<?php
// Le contenu enveloppé doit être focalisable et porter aria-describedby="{id}".
$id = $id ?? ('tip_' . substr(md5(uniqid('', true)), 0, 6));
$text = $text ?? '';
$positions = [
    'top' => 'bottom-full left-1/2 mb-2 -translate-x-1/2',
    'bottom' => 'top-full left-1/2 mt-2 -translate-x-1/2',
    'left' => 'right-full top-1/2 mr-2 -translate-y-1/2',
    'right' => 'left-full top-1/2 ml-2 -translate-y-1/2',
];
$posClass = $positions[$position ?? 'top'] ?? $positions['top'];
?>
<span class="group relative inline-flex">
    {!! $slot ?? '' !!}
    <span id="{{ $id }}" role="tooltip" class="pointer-events-none absolute z-50 {{ $posClass }} whitespace-nowrap rounded bg-slate-900 px-2 py-1 text-xs text-white opacity-0 transition-opacity group-hover:opacity-100 group-focus-within:opacity-100 dark:bg-slate-700">{{ $text }}</span>
</span>
