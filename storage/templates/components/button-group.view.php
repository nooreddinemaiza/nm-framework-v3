<?php
$vertical = (bool) ($vertical ?? false);
$label = $label ?? '';
$parentClass = $parentClass ?? $parent_class ?? '';
// Classes écrites en entier : coins arrondis seulement aux extrémités, bordures fusionnées
$layout = $vertical
    ? 'flex-col [&>*:not(:first-child)]:-mt-px [&>*:not(:first-child)]:rounded-t-none [&>*:not(:last-child)]:rounded-b-none'
    : 'flex-row [&>*:not(:first-child)]:-ml-px [&>*:not(:first-child)]:rounded-l-none [&>*:not(:last-child)]:rounded-r-none';
?>
<div role="group" @if($label !== '') aria-label="{{ $label }}" @endif class="inline-flex {{ $layout }} {{ $parentClass }}">
    {!! $slot ?? '' !!}
</div>
