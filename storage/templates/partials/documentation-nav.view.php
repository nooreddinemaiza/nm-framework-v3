{{-- documentation-nav.view — Paramètre : activeDoc (index, application, developpeur, statistiques) --}}
<?php
$focus = 'focus:outline-none focus-visible:ring-2 focus-visible:ring-[#ff7a1a] focus-visible:ring-offset-2 focus-visible:ring-offset-[#cfe8dc] dark:focus-visible:ring-offset-[#0c1c1a]';
$tabBase = 'inline-flex min-h-11 items-center whitespace-nowrap border-b-4 border-[#10302c] px-4 text-sm font-bold transition hover:-translate-y-0.5 dark:border-[#3a5f59] ' . $focus;
$tabOn   = 'bg-[#ff7a1a] text-[#10302c] underline underline-offset-4';
$tabOff  = 'bg-white text-[#10302c] hover:bg-[#ff7a1a] dark:bg-[#cfe8dc] dark:text-[#0c1c1a]';
$documentationBase = rtrim((string) ($documentationBase ?? '/documentation'), '/');
$tabs = [
    'index'        => [$documentationBase, 'Accueil'],
    'application'  => [$documentationBase . '/application', 'Application'],
    'developpeur'  => [$documentationBase . '/developpeur', 'Développeur'],
    'statistiques' => [$documentationBase . '/statistiques', 'Statistiques'],
];
?>
<nav aria-label="Documentation" class="-mx-4 mb-10 overflow-x-auto px-4 pb-2 pt-1 [scrollbar-width:none] sm:mx-0 sm:px-1">
    <ul class="flex gap-2">
        @foreach ($tabs as $key => $tab)
            <li class="shrink-0">
                <a href="{{ $tab[0] }}" class="{{ $tabBase }} {{ ($activeDoc ?? '') === $key ? $tabOn : $tabOff }}" @if(($activeDoc ?? '') === $key) aria-current="page" @endif>{{ $tab[1] }}</a>
            </li>
        @endforeach
    </ul>
</nav>