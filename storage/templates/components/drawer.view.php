<?php
// Panneau latéral. Même contrat que <x-modal> : id (évènement open-{id}), open, store, title, closable, footer.
$id = $id ?? ('drawer_' . substr(md5(uniqid('', true)), 0, 6));
$open = $open ?? 'open';
if (!empty($store)) { $open = "{$store}.{$open}"; }
$left = ($side ?? 'right') === 'left';
$sizes = ['sm' => 'max-w-xs', 'md' => 'max-w-md', 'lg' => 'max-w-xl'];
$sizeClass = $sizes[$size ?? 'md'] ?? $sizes['md'];
$sideClass = $left ? 'left-0' : 'right-0';
$from = $left ? '-translate-x-full' : 'translate-x-full';
$title = $title ?? '';
$closable = $closable ?? true;
?>
<div @if(!empty($xData)) x-data="{{ $xData }}" @endif x-on:open-{{ $id }}.window="{{ $open }} = true"
    x-on:keydown.escape.window="{{ $open }} = false" x-show="{{ $open }}" x-cloak style="display: none;"
    class="fixed inset-0 z-[60]" role="dialog" aria-modal="true" aria-labelledby="{{ $id }}-title">
    <div class="absolute inset-0 bg-black/50" @click="{{ $open }} = false" aria-hidden="true"></div>
    <div x-show="{{ $open }}" x-trap.noscroll="{{ $open }}"
        x-transition:enter="transition ease-out duration-200" x-transition:enter-start="{{ $from }}" x-transition:enter-end="translate-x-0"
        x-transition:leave="transition ease-in duration-150" x-transition:leave-start="translate-x-0" x-transition:leave-end="{{ $from }}"
        class="absolute inset-y-0 {{ $sideClass }} flex w-full {{ $sizeClass }} flex-col bg-white shadow-xl dark:bg-slate-900">
        <div class="flex items-center justify-between border-b border-slate-200 px-4 py-3 dark:border-slate-800">
            <h2 id="{{ $id }}-title" class="text-base font-semibold text-slate-900 dark:text-white">{{ $title }}</h2>
            @if($closable)<button type="button" @click="{{ $open }} = false" aria-label="Fermer" class="min-h-11 min-w-11 rounded-md opacity-60 hover:opacity-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"><x-svg name="close" /></button>@endif
        </div>
        <div class="flex-1 overflow-y-auto p-4">{!! $slot ?? '' !!}</div>
        @if($hasSlot('footer'))<div class="flex justify-end gap-2 border-t border-slate-200 px-4 py-3 dark:border-slate-800">{!! $getSlot('footer') !!}</div>@endif
    </div>
</div>
