<div x-data="{
        open: false,
        top: 0,
        left: 0,
        width: 224,
        toggle() {
            if (this.open) { this.open = false; return; }
            this.place();
            this.open = true;
            this.$nextTick(() => this.place());
        },
        place() {
            const r = this.$refs.btn.getBoundingClientRect();
            const h = this.$refs.menu ? this.$refs.menu.offsetHeight : 0;
            const gap = 4;
            this.left = Math.max(8, Math.min(r.right - this.width, window.innerWidth - this.width - 8));
            const below = r.bottom + gap;
            this.top = (below + h > window.innerHeight - 8 && r.top - gap - h > 8)
                ? r.top - gap - h
                : below;
        },
        close() { this.open = false; }
    }" @keydown.escape.window="close()" @scroll.window.capture="close()" @resize.window="close()"
    @click.window="if (open && !$refs.btn.contains($event.target) && !($refs.menu && $refs.menu.contains($event.target))) close()"
    class="relative">
    <button x-ref="btn" type="button" @click="toggle()" :aria-expanded="open" aria-haspopup="true"
        class="inline-flex cursor-pointer items-center gap-1 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-sm font-medium text-slate-700 transition-colors hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-teal-500/40 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800">
        Actions
        <svg class="h-4 w-4 transition-transform" :class="open && 'rotate-180'" viewBox="0 0 20 20"
            fill="currentColor" aria-hidden="true">
            <path fill-rule="evenodd"
                d="M5.23 7.21a.75.75 0 011.06.02L10 11.168l3.71-3.938a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z"
                clip-rule="evenodd" />
        </svg>
    </button>

    <template x-teleport="body">
        <div x-ref="menu" x-show="open" x-cloak x-transition.opacity @click="close()" role="menu"
            :style="`top:${top}px;left:${left}px;width:${width}px`"
            class="fixed z-[9999] overflow-hidden rounded-lg border border-slate-200 bg-white py-1 shadow-lg dark:border-slate-700 dark:bg-slate-900">
            {!! $getSlot() !!}
        </div>
    </template>
</div>
