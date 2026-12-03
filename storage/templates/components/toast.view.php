<?php
$id = $id ?? 'default';
$config = $config ?? [];
$toasts = $toasts ?? [];
$storeScript = $storeScript ?? '';

/**
 * Exemples d'utilisation
 * <x-toast position="bottom-right" :max="4">
 *   <x-slot:components variant="success" title="Enregistré" key="save">Changements sauvegardés.</x-slot:components>
 *   <x-slot:components variant="danger" duration="0">Erreur réseau.</x-slot:components>
 * </x-toast>
 * Alpine.store('toasts').success('Fait !', { title: 'OK' })
 * Alpine.store('toasts').show({ message, variant, duration, key, html }, 'default')
 * Alpine.store('toasts').configure('default', { position: 'bottom-center', max: 3 })
 * Alpine.store('toasts').dismiss(id, toastId) / clear(id) / update(id, toastId, {...})
 * window.dispatchEvent(new CustomEvent('toast', { detail: { message: 'Salut' } }))
 * 
 */
// Classes d'ancrage du conteneur (modifiables à chaud via le store : configure(id, { position })).
$positions = [
    'top-left' => 'top-0 left-0 items-start',
    'top-center' => 'top-0 left-1/2 -translate-x-1/2 items-center',
    'top-right' => 'top-0 right-0 items-end',
    'bottom-left' => 'bottom-0 left-0 items-start',
    'bottom-center' => 'bottom-0 left-1/2 -translate-x-1/2 items-center',
    'bottom-right' => 'bottom-0 right-0 items-end',
];

// Tailles (équivalent de $sizes dans Button) : classes Tailwind par élément.
// Modifiables à chaud via le store : configure(id, { size: 'lg' }).
$sizes = [
    'xs' => [
        'container' => 'max-w-[16rem] p-2',
        'body' => 'gap-2 py-2 pl-4 pr-2',
        'accent' => 'w-0.5',
        'icon' => 'h-6 w-6',
        'svg' => 'h-4 w-4',
        'title' => 'text-xs',
        'text' => 'text-xs',
        'close' => 'h-5 w-5',
        'closeSvg' => 'h-3 w-3',
    ],
    'sm' => [
        'container' => 'max-w-xs p-3',
        'body' => 'gap-2.5 py-2.5 pl-4 pr-2.5',
        'accent' => 'w-1',
        'icon' => 'h-7 w-7',
        'svg' => 'h-4 w-4',
        'title' => 'text-xs',
        'text' => 'text-xs',
        'close' => 'h-6 w-6',
        'closeSvg' => 'h-3.5 w-3.5',
    ],
    'md' => [
        'container' => 'max-w-sm p-4',
        'body' => 'gap-3 py-3 pl-5 pr-3',
        'accent' => 'w-1',
        'icon' => 'h-8 w-8',
        'svg' => 'h-5 w-5',
        'title' => 'text-sm',
        'text' => 'text-sm',
        'close' => 'h-7 w-7',
        'closeSvg' => 'h-4 w-4',
    ],
    'lg' => [
        'container' => 'max-w-md p-5',
        'body' => 'gap-3.5 py-4 pl-6 pr-4',
        'accent' => 'w-1.5',
        'icon' => 'h-10 w-10',
        'svg' => 'h-6 w-6',
        'title' => 'text-base',
        'text' => 'text-base',
        'close' => 'h-8 w-8',
        'closeSvg' => 'h-5 w-5',
    ],
    'xl' => [
        'container' => 'max-w-lg p-6',
        'body' => 'gap-4 py-5 pl-7 pr-5',
        'accent' => 'w-2',
        'icon' => 'h-12 w-12',
        'svg' => 'h-7 w-7',
        'title' => 'text-lg',
        'text' => 'text-lg',
        'close' => 'h-9 w-9',
        'closeSvg' => 'h-5 w-5',
    ],
];

// Styles par variante : accent, pastille d'icône, barre de progression.
$styles = [
    'info' => [
        'bar' => 'bg-sky-500',
        'icon' => 'bg-sky-100 text-sky-600 dark:bg-sky-500/15 dark:text-sky-400',
    ],
    'success' => [
        'bar' => 'bg-emerald-500',
        'icon' => 'bg-emerald-100 text-emerald-600 dark:bg-emerald-500/15 dark:text-emerald-400',
    ],
    'warning' => [
        'bar' => 'bg-amber-500',
        'icon' => 'bg-amber-100 text-amber-600 dark:bg-amber-500/15 dark:text-amber-400',
    ],
    'danger' => [
        'bar' => 'bg-red-500',
        'icon' => 'bg-red-100 text-red-600 dark:bg-red-500/15 dark:text-red-400',
    ],
];

$icons = [
    'info' => '<path stroke-linecap="round" stroke-linejoin="round" d="M11.25 11.25l.041-.02a.75.75 0 011.063.852l-.708 2.836a.75.75 0 001.063.853l.041-.021M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-9-3.75h.008v.008H12V8.25z" />',
    'success' => '<path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />',
    'warning' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />',
    'danger' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z" />',
];

// État initial du composant (JSON valide en JS, échappé pour l'attribut HTML).
$jsonFlags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP;
$xDataJson = json_encode([
    'id' => $id,
    'boot' => ['config' => $config, 'toasts' => $toasts],
    'positions' => $positions,
    'sizes' => $sizes,
    'styles' => $styles,
], $jsonFlags);
// `s` : classes de la taille courante (suit le store, donc configure(id, { size }) s'applique à chaud).
$xData = htmlspecialchars(
    substr($xDataJson, 0, -1)
        . ",get s(){return this.sizes[this.\$store.toasts.config(this.id).size]||this.sizes.md}}",
    ENT_QUOTES
);
?>
{!! $storeScript !!}
<div x-data="{!! $xData !!}" x-init="$store.toasts.register(id, boot)" role="region" aria-live="polite"
    aria-label="Notifications"
    :class="[positions[$store.toasts.config(id).position] || positions['top-right'], s.container]"
    class="pointer-events-none fixed z-[100] flex w-full flex-col gap-3 {{ $class ?? '' }}"
    @foreach ($attributes ?? [] as $attrName=> $attrValue)
    {{ $attrName }}="{!! $attrValue !!}"
    @endforeach >

    <template x-for="toast in $store.toasts.items(id)" :key="toast.id">
        <div x-show="toast.visible" x-transition:enter="transform transition ease-out duration-300"
            x-transition:enter-start="translate-y-2 scale-95 opacity-0"
            x-transition:enter-end="translate-y-0 scale-100 opacity-100"
            x-transition:leave="transform transition ease-in duration-200"
            x-transition:leave-start="scale-100 opacity-100" x-transition:leave-end="scale-95 opacity-0"
            @mouseenter="$store.toasts.pause(id, toast.id)" @mouseleave="$store.toasts.resume(id, toast.id)"
            role="alert"
            class="pointer-events-auto relative w-full overflow-hidden rounded-2xl bg-white/90 shadow-lg shadow-black/5 ring-1 ring-gray-900/10 backdrop-blur dark:bg-gray-900/90 dark:ring-white/10">

            <div class="absolute inset-y-0 left-0" :class="[styles[toast.variant].bar, s.accent]"></div>

            <div class="flex items-start" :class="s.body">
                <div class="flex flex-shrink-0 items-center justify-center rounded-full"
                    :class="[styles[toast.variant].icon, s.icon]">
                    <?php foreach ($icons as $name => $path): ?>
                        <svg x-show="toast.variant === '<?= $name ?>'" xmlns="http://www.w3.org/2000/svg" fill="none"
                            viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" :class="s.svg">
                            <?= $path ?>
                        </svg>
                    <?php endforeach; ?>
                </div>

                <div class="min-w-0 flex-1 pt-0.5">
                    <p x-show="toast.title" x-text="toast.title" :class="s.title"
                        class="font-semibold text-gray-900 dark:text-gray-100"></p>
                    <p x-show="toast.message" x-text="toast.message" :class="s.text"
                        class="text-gray-600 dark:text-gray-300"></p>
                    <div x-show="toast.html" x-html="toast.html" :class="s.text"
                        class="text-gray-600 dark:text-gray-300"></div>
                </div>

                <button type="button" x-show="toast.dismissible" @click="$store.toasts.dismiss(id, toast.id)"
                    aria-label="Fermer" :class="s.close"
                    class="flex flex-shrink-0 items-center justify-center rounded-full text-gray-400 transition-colors duration-200 hover:bg-gray-100 hover:text-gray-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 dark:text-gray-500 dark:hover:bg-gray-800 dark:hover:text-gray-300 dark:focus-visible:ring-indigo-400">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" :class="s.closeSvg">
                        <path
                            d="M6.28 5.22a.75.75 0 00-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 101.06 1.06L10 11.06l3.72 3.72a.75.75 0 101.06-1.06L11.06 10l3.72-3.72a.75.75 0 00-1.06-1.06L10 8.94 6.28 5.22z" />
                    </svg>
                </button>
            </div>

            <div x-show="toast.duration > 0 && $store.toasts.config(id).progress"
                class="absolute inset-x-0 bottom-0 h-0.5 bg-gray-900/5 dark:bg-white/10">
                <div class="h-full origin-left opacity-70" :class="styles[toast.variant].bar"
                    style="animation-name: toast-progress; animation-timing-function: linear; animation-fill-mode: forwards;"
                    :style="{ animationDuration: toast.duration + 'ms', animationPlayState: toast.paused ? 'paused' : 'running' }">
                </div>
            </div>
        </div>
    </template>
</div>