<?php
$sm = $sm ?? null;
$md = $md ?? null;
$lg = $lg ?? null;
$xl = $xl ?? null;
$auto = $auto ?? false;

if ($auto) {
    $colClass = 'col-auto';
} else {
    $colClass = 'col';
    if ($sm)
        $colClass .= ' col-sm-' . $sm;
    if ($md)
        $colClass .= ' col-md-' . $md;
    if ($lg)
        $colClass .= ' col-lg-' . $lg;
    if ($xl)
        $colClass .= ' col-xl-' . $xl;
}
?>
@if($components)
    @if(is_array($components))
        @foreach($components as $component)
            <div class="{{$class ?? $colClass  }} ">
                {!! $component !!}
            </div>
        @endforeach
    @else
    <div class="{{$class ?? $colClass  }} ">
        {!! $components !!}
    </div>
    @endif
@endif