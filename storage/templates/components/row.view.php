<?php
$align = $align ?? 'start';
$justify = $justify ?? 'start';
$gutter = $gutter ?? 'md';

$alignClass = match($align) {
    'center' => 'items-center',
    'end' => 'items-end',
    'stretch' => 'items-stretch',
    default => 'items-start',
};

$justifyClass = match($justify) {
    'center' => 'justify-center',
    'end' => 'justify-end',
    'between' => 'justify-between',
    'around' => 'justify-around',
    'evenly' => 'justify-evenly',
    default => 'justify-start',
};

$gutterClass = match($gutter) {
    'none' => 'gap-0',
    'sm' => 'gap-2',
    'lg' => 'gap-6',
    'xl' => 'gap-8',
    default => 'gap-4',
};
?>
<div class="row flex flex-wrap <?= $alignClass ?> <?= $justifyClass ?> <?= $gutterClass ?>">
    {!! $slot ?? '' !!}
</div>