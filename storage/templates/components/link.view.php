<?php
$variants = [
    'default' => 'text-indigo-600 hover:text-indigo-700 underline-offset-4 hover:underline dark:text-indigo-400 dark:hover:text-indigo-300',
    'muted' => 'text-slate-600 hover:text-slate-900 dark:text-slate-300 dark:hover:text-white',
    'nav' => 'text-slate-700 hover:bg-slate-100 rounded-lg px-3 py-2 dark:text-slate-200 dark:hover:bg-slate-800',
];
$variantClass = $variants[$variant ?? 'default'] ?? $variants['default'];
$href = $href ?? '#';
$external = (bool) ($external ?? false);
$label = $label ?? '';
$extra = trim((string) ($class ?? ''));
?>
<a href="{{ $href }}" class="inline-flex items-center gap-1 text-sm font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 {{ $variantClass }} {{ $extra }}"
    @if($external) target="_blank" rel="noopener noreferrer" @endif
    @foreach(($attributes ?? []) as $attrName => $attrValue) {{ $attrName }}="{{ $attrValue }}" @endforeach>
    @if($label !== '') {{ $label }} @else {!! $slot ?? '' !!} @endif
    @if($external)<span class="sr-only">(nouvel onglet)</span>@endif
</a>
