<?php
// x-avatar
$sizes = [
    'sm' => 'avatar-sm',
    'md' => 'avatar-md',
    'lg' => 'avatar-lg',
    'xl' => 'avatar-xl',
];
$sizeClass = $sizes[$size] ?? $sizes['md'];
$status = $status ?? null;
$statusClasses = [
    'online'  => 'avatar-status-online',
    'offline' => 'avatar-status-offline',
    'busy'    => 'avatar-status-busy',
    'away'    => 'avatar-status-away',
];
$js = $js ?? false;
if(!$js)
    $initials = !empty($name) ? \Core\Support\Str::initials($name) : '';
?>
<span class="avatar-wrapper">
    @if ($src !== null)
    <span class="avatar {{ $sizeClass }}" style="{{ $rounded ? '' : 'border-radius: var(--radius-md);' }}">
        @if ($js)
        <img :src="{{ $src }}" @if ($name) :title="{{ $name }}" @endif loading="lazy">
        @else
        <img src="{{ $src }}"  @if ($name) title="{{ $name }}" @endif loading="lazy">
        @endif
    </span>
    @else
        @if(!empty($initials))
        <span class="avatar {{ $sizeClass }}" style="{{ $rounded ? '' : 'border-radius: var(--radius-md);' }} background-color: rgb(var(--indigo-100)); color: rgb(var(--indigo-700));"
        @if ($js)
        x-text="{{ $initials }}.charAt(0).toUpperCase()"
        @endif
        >
            {{ $initials }}
        </span>
        @endif
    @endif

        @if ($js)
            @if ($status)
                <span class="avatar-status"
                :class="{{ $status }} == 1 ? 'avatar-status-online' : 'avatar-status-offline'"
                :title="{{ $status }} ? 'En ligne' : 'Hors ligne'"
                ></span>
            @endif
        @else
            @if ($status && isset($statusClasses[$status]))
            <span class="avatar-status {{ $statusClasses[$status] }}"></span>
            @endif
        @endif

</span>