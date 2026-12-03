<?php
$items = $items ?? [];
$separator = $separator ?? '/';
$home = $home ?? [
    'label' => 'Accueil',
    'url' => '/',
    'icon' => '<svg class="h-4 w-4 flex-shrink-0" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M10.707 2.293a1 1 0 00-1.414 0l-7 7a1 1 0 001.414 1.414L4 10.414V17a1 1 0 001 1h2a1 1 0 001-1v-2a1 1 0 011-1h2a1 1 0 011 1v2a1 1 0 001 1h2a1 1 0 001-1v-6.586l.293.293a1 1 0 001.414-1.414l-7-7z" /></svg>'
];
$showHome = $showHome ?? true;
$homeLabel = $homeLabel ?? false;

// N'accepte que des noms d'attributs valides, comme le reste du système de composants
$isValidAttrName = static fn(string $key): bool => (bool) preg_match('/^[a-zA-Z_:][a-zA-Z0-9_:.-]*$/', $key);

$lastIndex = count($items) - 1;

$linkClass = 'inline-flex items-center gap-1 text-slate-500 hover:text-indigo-600 transition-colors duration-150 '
    . 'rounded-md px-1 py-0.5 -mx-1 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 '
    . 'dark:text-slate-400 dark:hover:text-indigo-400';
?>
<nav aria-label="Fil d'Ariane" class="w-full overflow-x-auto" @foreach ($attributes ?? [] as $key=> $value)
    @if ($isValidAttrName((string) $key))
    {{ $key }}="{{ $value }}"
    @endif
    @endforeach
    >
    <ol class="flex flex-nowrap items-center gap-1.5 text-sm whitespace-nowrap">
        @if ($showHome)
        <li class="flex items-center">
            <a href="{{ $home['url'] ?? '/'}}" class="{{ $linkClass }}">
                {!! $home['icon'] ?? '' !!}
                @if($homeLabel)
                <span class="text-gray-600 dark:text-gray-300">
                    {{ $home['label'] ?? '' }}
                </span>
                @endif
            </a>
        </li>
        @endif

        @foreach ($items as $index => $item)
        <li class="flex items-center gap-1.5">
            <span class="flex-shrink-0 select-none text-slate-300 dark:text-slate-600" aria-hidden="true">{{ $separator
                }}</span>
            @if ($index === $lastIndex && empty($item['url']))
            {!! $item['icon'] ?? '' !!}
            <span class="truncate max-w-[10rem] sm:max-w-xs font-medium text-slate-700 dark:text-slate-200"
                aria-current="page">
                {{ $item['label'] ?? '' }}
            </span>
            @else
            <a href="{{ $item['url'] ?? '#' }}" class="{{ $linkClass }} truncate max-w-[10rem] sm:max-w-xs">
                {!! $item['icon'] ?? '' !!}
                <span class="text-gray-600 dark:text-gray-300">
                    {{ $item['label'] ?? '' }}
                </span>
            </a>
            @endif
        </li>
        @endforeach
    </ol>
</nav>