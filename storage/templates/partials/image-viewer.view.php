@cdn('scripts','/dashboard/assets/scripts/image-viewer.js')

<div x-cloak x-data data-image-viewer x-show="$store.imageViewer.open" x-transition.opacity.duration.150ms
    @click.self="$store.imageViewer.close()"
    class="fixed inset-0 z-[100] flex flex-col items-center justify-center gap-3 bg-slate-950/85 p-4 backdrop-blur-sm sm:p-8"
    role="dialog" aria-modal="true" aria-label="Aperçu de l’image">

    <button type="button" @click="$store.imageViewer.close()" aria-label="Fermer l’aperçu"
        class="absolute right-3 top-3 flex h-10 w-10 items-center justify-center rounded-full bg-white/10 text-white transition hover:bg-white/20 focus:outline-none focus-visible:ring-2 focus-visible:ring-white sm:right-5 sm:top-5 dark:bg-white/10 dark:hover:bg-white/20">
        <i class="fa-solid fa-xmark"></i>
    </button>

    <div class="relative flex max-h-full max-w-full items-center justify-center">
        <span x-show="!$store.imageViewer.loaded"
            class="absolute h-10 w-10 animate-spin rounded-full border-2 border-white/30 border-t-white"></span>

        <!-- x-if force Alpine à détruire/recréer l'img => @load se déclenche à chaque fois -->
        <template x-if="$store.imageViewer.open && $store.imageViewer.src">
            <img data-no-zoom :key="$store.imageViewer.src" :src="$store.imageViewer.src" :alt="$store.imageViewer.alt"
                @load="$store.imageViewer.loaded = true" @error="$store.imageViewer.loaded = true"
                class="max-h-[80vh] max-w-full rounded-xl object-contain shadow-2xl ring-1 ring-white/10 transition-opacity duration-200"
                :class="$store.imageViewer.loaded ? 'opacity-100' : 'opacity-0'">
        </template>
    </div>

    <p x-show="$store.imageViewer.alt" x-text="$store.imageViewer.alt"
        class="max-w-xl truncate rounded-full bg-white/10 px-4 py-1.5 text-sm text-white/90"></p>
</div>