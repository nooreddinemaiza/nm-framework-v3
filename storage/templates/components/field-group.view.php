<?php
$legend = $legend ?? '';
$help = $help ?? '';
$error = $error ?? '';
$orientation = ($orientation ?? 'vertical') === 'horizontal' ? 'sm:flex-row sm:flex-wrap sm:gap-6' : 'flex-col gap-3';
$gid = $id ?? ('fg_' . substr(md5(uniqid('', true)), 0, 6));
$describedBy = trim(($help !== '' ? "$gid-help " : '') . ($error !== '' ? "$gid-error" : ''));
$parentClass = $parentClass ?? $parent_class ?? '';
?>
<fieldset class="min-w-0 {{ $parentClass }}" @if($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif @if($error !== '') aria-invalid="true" @endif>
    @if($legend !== '')<legend class="mb-2 text-sm font-medium text-slate-900 dark:text-slate-100">{{ $legend }}</legend>@endif
    <div class="flex {{ $orientation }}">{!! $slot ?? '' !!}</div>
    @if($help !== '')<p id="{{ $gid }}-help" class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $help }}</p>@endif
    @if($error !== '')<p id="{{ $gid }}-error" role="alert" class="mt-1 text-xs text-red-600 dark:text-red-400">{{ $error }}</p>@endif
</fieldset>
