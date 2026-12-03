<?php
$fluid = $fluid ?? false;
$size = $size ?? 'xl';
$reduiceable = $reduiceable ?? false;
$title = $title ?? null;
$open = $open ?? false;
$accent = $accent ?? null;

$scrollable = $scrollable ?? false;
$maxHeight = $maxHeight ?? null;
$scrollShadow = $scrollShadow ?? false;
$scrollToTopButton = $scrollToTopButton ?? false;
$stickyHeader = $stickyHeader ?? false;
$stickyFooter = $stickyFooter ?? false;
$bordered = $bordered ?? false;
$radius = $radius ?? null;
$padded = $padded ?? false;

$sizeClass = match ($size) {
    'sm' => 'container-sm',
    'md' => 'container-md',
    'lg' => 'container-lg',
    'xl' => 'container-xl',
    'xxl' => 'container-xxl',
    default => 'container',
};

$containerClass = $fluid ? 'container-fluid' : $sizeClass;

// On unifie les deux façons d'injecter du contenu :
// - $slot       : rendu direct (première syntaxe)
// - $components : tableau d'objets Slot (deuxième syntaxe, x-slot:components)
//
// Chaque $component est un Slot complet : ->content ET ->attributes. On ne
// se contente donc plus de concaténer le contenu brut — on enveloppe chaque
// occurrence dans un wrapper qui porte sa propre classe (mergeClasses,
// combinée à une classe par défaut) et ses propres attributs HTML bruts
// (renderAttributes, qui va chercher aussi bien les clés au premier niveau
// que le sac imbriqué sous 'attributes', ex: <x-slot:components
// class="highlight" :attributes="['data-id' => 5]">).
//
// Une propriété "logique" non destinée au HTML (ex: icon="star" pour
// choisir une icône) se lit séparément avec attr(), sans passer par le
// wrapper : $attr($component->attributes, 'icon').
$content = '';
if (!empty($components)) {
    foreach ($components as $component) {
        $itemClass = $mergeClasses($component->attributes, 'container-item');
        $itemAttrs = $renderAttributes($component->attributes);
        $content .= '<div class="' . htmlspecialchars($itemClass, ENT_QUOTES) . '"'
            . ($itemAttrs !== '' ? ' ' . $itemAttrs : '')
            . '>' . $component->content . '</div>';
    }
} else {
    $content = $slot ?? '';
}

// Footer optionnel : <x-slot:footer>...</x-slot:footer>, géré via les
// helpers hasSlot()/getSlot() déjà injectés par Component::render().
$hasFooter = $hasSlot('footer');
$footerContent = $hasFooter ? $getSlot('footer') : '';

// Actions optionnelles à côté du titre / du chevron : <x-slot:actions>...
// </x-slot:actions>. Rendu à droite de l'en-tête, en dehors du bouton de
// bascule pour que cliquer sur un bouton d'action ne replie/déplie pas la
// section (les deux zones cliquables sont des frères, pas imbriquées).
$hasActions = $hasSlot('actions');
$actionsContent = $hasActions ? $getSlot('actions') : '';

$hasTitle = $hasSlot('title');
$title = $hasTitle ? $getSlot('title') : ($title ?? '');

$bodyPaddingClass = $padded ? 'px-4 py-3' : '';

// Style "container" volontairement différent du composant Card : coins plus
// arrondis, contour fin (ring) plutôt qu'une ombre marquée, et un liseré
// dégradé en haut qui sert de signature visuelle. $bordered accentue ce
// contour pour les cas où le container doit ressortir davantage.
$borderClass = $bordered
    ? 'ring-1 ring-gray-300 dark:ring-gray-700'
    : 'ring-1 ring-gray-200/70 dark:ring-gray-800';
$borderClass .= $radius ? " {$radius}" : "";
// Classes de scrollbar fine + comportement de scroll, appliquées uniquement
// si scrollable=true. La hauteur max passe en style inline car elle est
// arbitraire (px, vh, rem...) et n'a pas d'équivalent en classe utilitaire fixe.
$scrollAreaClasses = $scrollable
    ? 'overflow-y-auto overscroll-contain scroll-smooth '
    . '[&::-webkit-scrollbar]:w-2 '
    . '[&::-webkit-scrollbar-track]:bg-transparent '
    . '[&::-webkit-scrollbar-thumb]:bg-gray-300 dark:[&::-webkit-scrollbar-thumb]:bg-gray-600 '
    . '[&::-webkit-scrollbar-thumb]:rounded-full'
    : '';
$scrollAreaStyle = ($scrollable && $maxHeight) ? "max-height: {$maxHeight};" : '';

$headerBgClass = $stickyHeader ? 'sticky top-0 z-20 bg-white/95 dark:bg-gray-900/95 backdrop-blur' : '';
?>

<div class="{{ $containerClass }} bg-white dark:bg-gray-900 shadow-sm dark:shadow-black/20 overflow-hidden {{ $borderClass }} {{ $class ?? '' }}"
    @foreach ($attributes as $attrName=> $attrValue)
    {{ $attrName }}="{!! $attrValue !!}"
    @endforeach >

    @if($accent)
    <div class="{{ $accent }}"></div>
    @endif

    @if($reduiceable)
    <div x-data="{ open: {{$open ? 'true' : 'false'}} }"
        class="border-b border-gray-200 dark:border-gray-700 last:border-b-0">

        <div class="flex items-center justify-between gap-3 px-6 py-2 overflow-x-auto {{ $headerBgClass }}">
            <button type="button" @click="open = !open" :aria-expanded="open.toString()"
                class="flex min-w-0 flex-1 items-center gap-2 rounded-lg text-left
                       hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors duration-200
                       focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 dark:focus-visible:ring-indigo-400 focus-visible:ring-offset-2 dark:focus-visible:ring-offset-gray-900">
                @if($title)
                <span class="truncate text-gray-800 dark:text-gray-100 text-lg font-semibold">{!! $title !!}</span>
                @endif
            </button>

            <div class="flex flex-shrink-0 items-center gap-2">
                @if($hasActions)
                <div class="flex items-center gap-2">
                    {!! $actionsContent !!}
                </div>
                @endif

                <button type="button" @click="open = !open" :aria-expanded="open.toString()"
                    aria-label="Réduire ou déplier la section"
                    class="flex h-8 w-8 flex-shrink-0 items-center justify-center rounded-full text-gray-500 dark:text-gray-400
                           hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-gray-800 dark:hover:text-gray-200 transition-colors duration-200
                           focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 dark:focus-visible:ring-indigo-400 focus-visible:ring-offset-2 dark:focus-visible:ring-offset-gray-900">
                    <svg class="w-5 h-5 transform transition-transform duration-300" :class="{ 'rotate-180': open }"
                        xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                    </svg>
                </button>
            </div>
        </div>

        <div class="grid transition-[grid-template-rows] duration-300 ease-in-out"
            :class="open ? 'grid-rows-[1fr]' : 'grid-rows-[0fr]'">
            <div class="overflow-hidden">
                <div class="bg-gray-50/70 dark:bg-gray-800/40" x-data="{
                        scrollable: {{ $scrollable ? 'true' : 'false' }},
                        atTop: true,
                        atBottom: true,
                        checkScroll() {
                            const el = $refs.scrollArea;
                            if (!el) return;
                            this.atTop = el.scrollTop <= 0;
                            this.atBottom = Math.ceil(el.scrollTop + el.clientHeight) >= el.scrollHeight;
                        }
                    }" x-init="scrollable && $nextTick(() => checkScroll())">
                    <div class="relative">
                        @if($scrollable && $scrollShadow)
                        <div class="pointer-events-none absolute inset-x-0 top-0 h-6 bg-gradient-to-b from-gray-50 dark:from-gray-800 to-transparent transition-opacity duration-200 z-10"
                            :class="atTop ? 'opacity-0' : 'opacity-100'"></div>
                        @endif

                        <div x-ref="scrollArea" @if($scrollable) @scroll.passive="checkScroll" @endif
                            class="{{ $bodyPaddingClass }} {{ $scrollAreaClasses }}" @if($scrollAreaStyle)
                            style="{{ $scrollAreaStyle }}" @endif>
                            {!! $content !!}
                        </div>

                        @if($scrollable && $scrollShadow)
                        <div class="pointer-events-none absolute inset-x-0 bottom-0 h-6 bg-gradient-to-t from-gray-50 dark:from-gray-800 to-transparent transition-opacity duration-200 z-10"
                            :class="atBottom ? 'opacity-0' : 'opacity-100'"></div>
                        @endif

                        @if($scrollable && $scrollToTopButton)
                        <button type="button" x-show="!atTop" x-transition.opacity
                            @click="$refs.scrollArea.scrollTo({ top: 0, behavior: 'smooth' })" class="absolute bottom-2 right-2 z-20 flex h-8 w-8 items-center justify-center rounded-full
                                   bg-gray-800/80 text-white shadow hover:bg-gray-800 dark:bg-gray-100/80 dark:text-gray-900 dark:hover:bg-gray-100
                                   transition-colors duration-200" aria-label="Remonter en haut">
                            <svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"
                                stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M5 15l7-7 7 7" />
                            </svg>
                        </button>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
    @else

    @if($title || $hasActions)
    <div
        class="flex items-center justify-between gap-3 px-6 py-2 border-b border-gray-200 dark:border-gray-700 {{ $headerBgClass }}">
        @if($title)
        <span class="truncate text-gray-800 dark:text-gray-100 text-lg font-semibold">{!! $title !!}</span>
        @endif

        @if($hasActions)
        <div class="ml-auto flex flex-shrink-0 items-center gap-2">
            {!! $actionsContent !!}
        </div>
        @endif
    </div>
    @endif

    <div x-data="{
            scrollable: {{ $scrollable ? 'true' : 'false' }},
            atTop: true,
            atBottom: true,
            checkScroll() {
                const el = $refs.scrollArea;
                if (!el) return;
                this.atTop = el.scrollTop <= 0;
                this.atBottom = Math.ceil(el.scrollTop + el.clientHeight) >= el.scrollHeight;
            }
        }" x-init="scrollable && $nextTick(() => checkScroll())" class="relative">

        @if($scrollable && $scrollShadow)
        <div class="pointer-events-none absolute inset-x-0 top-0 h-6 bg-gradient-to-b from-white dark:from-gray-900 to-transparent transition-opacity duration-200 z-10"
            :class="atTop ? 'opacity-0' : 'opacity-100'"></div>
        @endif

        <div x-ref="scrollArea" @if($scrollable) @scroll.passive="checkScroll" @endif
            class="{{ $bodyPaddingClass }} {{ $scrollAreaClasses }}" @if($scrollAreaStyle)
            style="{{ $scrollAreaStyle }}" @endif>
            {!! $content !!}
        </div>

        @if($scrollable && $scrollShadow)
        <div class="pointer-events-none absolute inset-x-0 bottom-0 h-6 bg-gradient-to-t from-white dark:from-gray-900 to-transparent transition-opacity duration-200 z-10"
            :class="atBottom ? 'opacity-0' : 'opacity-100'"></div>
        @endif

        @if($scrollable && $scrollToTopButton)
        <button type="button" x-show="!atTop" x-transition.opacity
            @click="$refs.scrollArea.scrollTo({ top: 0, behavior: 'smooth' })" class="absolute bottom-2 right-2 z-20 flex h-8 w-8 items-center justify-center rounded-full
                   bg-gray-800/80 text-white shadow hover:bg-gray-800 dark:bg-gray-100/80 dark:text-gray-900 dark:hover:bg-gray-100
                   transition-colors duration-200" aria-label="Remonter en haut">
            <svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"
                stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 15l7-7 7 7" />
            </svg>
        </button>
        @endif
    </div>
    @endif

    @if($hasFooter)
    <div
        class="{{ $stickyFooter ? 'sticky bottom-0 z-20' : '' }} border-t border-gray-200 dark:border-gray-700 bg-gray-50/70 dark:bg-gray-800/40 px-6 py-3">
        {!! $footerContent !!}
    </div>
    @endif
</div>