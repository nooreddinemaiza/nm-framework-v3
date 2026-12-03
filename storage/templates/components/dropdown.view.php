<?php
// items : [['label'=>'..','href'=>'..'] | ['label'=>'..','click'=>'expr Alpine','danger'=>true] | ['divider'=>true]]
$items = $items ?? [];
$label = $label ?? '';
$align = ($align ?? 'right') === 'left' ? 'left-0' : 'right-0';
$parentClass = $parentClass ?? $parent_class ?? '';
$hasTrigger = $hasSlot('trigger');
$triggerHtml = $hasTrigger ? $getSlot('trigger') : '';
$itemBase = 'flex w-full items-center gap-2 rounded px-3 py-2 text-left text-sm focus:outline-none ';
$itemNormal = $itemBase . 'text-slate-700 hover:bg-slate-100 focus:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-800 dark:focus:bg-slate-800';
$itemDanger = $itemBase . 'text-red-600 hover:bg-red-50 focus:bg-red-50 dark:text-red-400 dark:hover:bg-red-500/10 dark:focus:bg-red-500/10';
?>
<div class="relative inline-block {{ $parentClass }}"
    x-data="{ open: false,
      items() { return [...this.$refs.menu.querySelectorAll('[role=menuitem]')] },
      move(d) { const i = this.items(); const n = i.indexOf(document.activeElement); i[(n + d + i.length) % i.length]?.focus() },
      toggle() { this.open = !this.open; if (this.open) this.$nextTick(() => this.items()[0]?.focus()) },
      close() { this.open = false; this.$refs.trigger.focus() } }"
    @keydown.escape="open && close()" @click.outside="open = false">
    <button type="button" x-ref="trigger" @click="toggle()" @keydown.arrow-down.prevent="open ? move(1) : toggle()"
        aria-haspopup="menu" :aria-expanded="open"
        class="inline-flex min-h-11 items-center gap-2 rounded-lg px-2 text-sm font-medium hover:bg-slate-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 dark:hover:bg-slate-800">
        @if($hasTrigger) {!! $triggerHtml !!} @else {{ $label }} @endif
    </button>
    <div x-ref="menu" x-show="open" x-cloak role="menu" @keydown.arrow-down.prevent="move(1)" @keydown.arrow-up.prevent="move(-1)"
        @keydown.tab="open = false"
        x-transition.opacity.duration.100ms
        class="absolute {{ $align }} z-50 mt-2 w-48 rounded-lg border border-slate-200 bg-white p-1 shadow-lg dark:border-slate-700 dark:bg-slate-900">
        @foreach($items as $item)
            @if(!empty($item['divider']))
            <div role="separator" class="my-1 h-px bg-slate-200 dark:bg-slate-700"></div>
            @elseif(!empty($item['href']))
            <a role="menuitem" tabindex="-1" href="{{ $item['href'] }}" class="{{ !empty($item['danger']) ? $itemDanger : $itemNormal }}">{{ $item['label'] ?? '' }}</a>
            @else
            <button type="button" role="menuitem" tabindex="-1" @click="{{ $item['click'] ?? '' }}; close()" class="{{ !empty($item['danger']) ? $itemDanger : $itemNormal }}">{{ $item['label'] ?? '' }}</button>
            @endif
        @endforeach
    </div>
</div>
