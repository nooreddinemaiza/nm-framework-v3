<?php
$sizeClasses = [
    'sm' => 'max-w-sm',
    'md' => 'max-w-lg',
    'lg' => 'max-w-2xl',
    'xl' => 'max-w-4xl',
    'xxl' => 'max-w-6xl',
];
$sizeClass = $sizeClasses[$size] ?? $sizeClasses['md'];
$open = $open ?? "open";
if (!empty($store)) {
    $open = "{$store}.{$open}";
}
$closeAction = $closeAction ?? "{$open} = false";
$style = $style ?? null;
// \Core\Debug\Debug::dump($body);
?>
<div {{ ($xData ?? '' ) ? "x-data=" . $xData : "" }} x-on:open-{{ $id }}.window="{{$open}} = true"
    x-on:keydown.escape.window="{{$closeAction}}" x-show="{{$open}}" x-cloak @if($style) style="{{ $style . " display:
    none;" }}" @else style="display: none;" @endif
    class="fixed inset-0 z-[60] flex items-center justify-center bg-black/50 px-4 py-6{{ $class ? $class:'' }}"
    role="dialog" aria-modal="true" aria-labelledby="{{ $id }}-title">
    @if($closable ?? false)
    <div x-show="{{$open}}" x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100" x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0" class="modal-backdrop {{ $class }}"
        @click="{{$closeAction}}"></div>
    @endif
    <div x-show="{{$open}}" x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0 scale-95" x-transition:enter-end="opacity-100 scale-100"
        x-transition:leave="transition ease-in duration-150" x-transition:leave-start="opacity-100 scale-100"
        x-transition:leave-end="opacity-0 scale-95" @if(!($closable ?? false)) @click.outside="{{$closeAction}}" @endif
        class="modal relative {{ $class }} {{ $sizeClass }}" style="position: static; transform: none; max-height: calc(100vh - 3rem);">
        @if ($closable ?? false || $title ?? null)
        <div class="modal-header">
            <div class="card-header-title" id="{{ $id }}-title">{!! $title !!}</div>
            @if ($closable ?? false)
            <button type="button" @click="{{$closeAction}}"
                class="rounded-md p-1 opacity-60 transition-opacity hover:opacity-100 focus:outline-none focus-ring"
                aria-label="Fermer">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-5 w-5">
                    <path
                        d="M6.28 5.22a.75.75 0 00-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 101.06 1.06L10 11.06l3.72 3.72a.75.75 0 101.06-1.06L11.06 10l3.72-3.72a.75.75 0 00-1.06-1.06L10 8.94 6.28 5.22z" />
                </svg>
            </button>
            @endif
        </div>
        @endif

        <div class="modal-body" style="max-height: 90vh;">
            {!! $content ?? '' !!}
            @if ($components !== null)
            @foreach($components as $component)
            <div @foreach($component->attributes as $k=>$v) {{ "$k = '$v'" }} @endforeach >
                {!! $component->content !!}
            </div>
            @endforeach
            @endif
            @if ($body ?? null)
            @foreach($body as $component)
            <div @foreach($component->attributes as $k=>$v) {{ "$k = '$v'" }} @endforeach >
                {!! $component->content !!}
            </div>
            @endforeach
            @endif
        </div>

        @if ($footer !== null)
        <div class="modal-footer">
            {!! $footer !!}
        </div>
        @endif
    </div>
</div>