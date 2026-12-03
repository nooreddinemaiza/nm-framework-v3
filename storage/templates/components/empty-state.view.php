<?php
// variant : empty | no-results | error
$variant = $variant ?? 'empty';
$tones = ['empty' => 'text-slate-400', 'no-results' => 'text-slate-400', 'error' => 'text-red-500'];
$toneClass = $tones[$variant] ?? $tones['empty'];
$title = $title ?? '';
$description = $description ?? '';
$parentClass = $parentClass ?? $parent_class ?? '';
?>
<div class="flex flex-col items-center justify-center px-4 py-12 text-center {{ $parentClass }}" @if($variant === 'error') role="alert" @endif>
    @if($hasSlot('icon'))<div class="mb-3 {{ $toneClass }}" aria-hidden="true">{!! $getSlot('icon') !!}</div>@endif
    @if($title !== '')<h3 class="text-base font-semibold text-slate-900 dark:text-white">{{ $title }}</h3>@endif
    @if($description !== '')<p class="mt-1 max-w-sm text-sm text-slate-500 dark:text-slate-400">{{ $description }}</p>@endif
    @if($hasSlot('actions'))<div class="mt-4 flex flex-wrap justify-center gap-2">{!! $getSlot('actions') !!}</div>@endif
</div>
