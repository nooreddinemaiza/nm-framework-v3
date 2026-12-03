<?php
$label = $label ?? '';
$value = $value ?? '';
$delta = $delta ?? '';
$trend = $trend ?? 'flat'; // up | down | flat
$hint = $hint ?? '';
$loading = (bool) ($loading ?? false);
$trendClasses = [
    'up' => 'text-emerald-600 dark:text-emerald-400',
    'down' => 'text-red-600 dark:text-red-400',
    'flat' => 'text-slate-500 dark:text-slate-400',
];
$trendClass = $trendClasses[$trend] ?? $trendClasses['flat'];
$trendText = ['up' => 'en hausse', 'down' => 'en baisse', 'flat' => 'stable'][$trend] ?? '';
$parentClass = $parentClass ?? $parent_class ?? '';
?>
<div class="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900 {{ $parentClass }}" @if($loading) aria-busy="true" @endif>
    <div class="flex items-center justify-between">
        <p class="text-sm text-slate-500 dark:text-slate-400">{{ $label }}</p>
        @if($hasSlot('icon'))<span class="text-slate-400" aria-hidden="true">{!! $getSlot('icon') !!}</span>@endif
    </div>
    @if($loading)
    <x-skeleton variant="text" width="60%" parent_class="mt-3" />
    @else
    <p class="mt-2 text-2xl font-semibold text-slate-900 dark:text-white">{{ $value }}</p>
    @if($delta !== '')<p class="mt-1 text-xs font-medium {{ $trendClass }}">{{ $delta }}<span class="sr-only"> ({{ $trendText }})</span>@if($hint !== '') <span class="font-normal text-slate-500 dark:text-slate-400">{{ $hint }}</span>@endif</p>@endif
    @endif
</div>
