<?php
    $svgAttributes = $svgAttributes ?? '';
    $paths = $paths ?? [];
    $pathAttributes = $pathAttributes ?? '';
    $title = $title ?? '';
    $innerHtml = $innerHtml ?? '';    
?>
<svg {!! $svgAttributes !!}>
    @if ($title !== '')
        <title>{{ $title }}</title>
    @endif
    @foreach ($paths as $d)
        <path{!! $pathAttributes !!} d="{{ $d }}" />
    @endforeach
    {!! $innerHtml !!}
</svg>