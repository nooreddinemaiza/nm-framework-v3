<?php
// À placer dans un parent portant aria-busy="true". Décoratif : masqué aux lecteurs d'écran.
$variant = $variant ?? 'text'; // text | circle | rect
$lines = max(1, (int) ($lines ?? 1));
$width = $width ?? '100%';
$height = $height ?? ($variant === 'rect' ? '6rem' : ($variant === 'circle' ? '2.5rem' : '0.75rem'));
$shape = $variant === 'circle' ? 'rounded-full' : 'rounded';
$parentClass = $parentClass ?? $parent_class ?? '';
?>
<div class="space-y-2 {{ $parentClass }}" aria-hidden="true">
    @for($i = 0; $i < $lines; $i++)
    <div class="animate-pulse bg-slate-200 dark:bg-slate-700 {{ $shape }}" style="width: {{ $variant === 'circle' ? $height : ($i === $lines - 1 && $lines > 1 ? '70%' : $width) }}; height: {{ $height }}"></div>
    @endfor
</div>
