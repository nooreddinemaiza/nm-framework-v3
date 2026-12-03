<?php
$selectId = $id ?? ('select-' . substr(md5($name), 0, 8));
$hasError = $error !== '';
$options = $options ?? [];
$selectedValue = $selected ?? $defaultOption ?? null;
$hasWrapper = !empty($parent_class) || isset($hasParent);
?>
@if ($hasWrapper)
<div @if (!empty($parent_class)) class="{{ $parent_class }}" @endif>
@endif
    @if ($label !== '')
    <label for="{{ $selectId }}" class="label{{ $required ? ' label-required' : '' }}">{{ $label }}</label>
    @endif

    <select id="{{ $selectId }}" name="{{ $name }}"
        @if ($required) required @endif
        @if ($disabled) disabled @endif
        @if ($hasError) aria-invalid="true" aria-describedby="{{ $selectId }}-error" @endif
        class="select {{ $hasError ? 'input-error' : '' }} {{ $class ?? '' }}"
        @foreach ($attributes ?? [] as $attrKey => $attrValue)
            {{ $attrKey }}="{{ $attrValue }}"
        @endforeach
        {{ ($xModel ?? '') ? "x-model=$xModel" : '' }}>
        @if ($placeholder !== '')
        <option value="" @if ($selectedValue === null) selected @endif disabled>{{ $placeholder }}</option>
        @endif
        @foreach ($options as $option)
        <option value="{{ $option['value'] }}"
            @if ($option['disabled']) disabled @endif
            @if ((string) $selectedValue === $option['value'] || $option['selected']) selected @endif>
            {{ $option['label'] }}
        </option>
        @endforeach
    </select>

    @if ($hasError)
    <p id="{{ $selectId }}-error" class="field-error-msg">{{ $error }}</p>
    @endif
@if ($hasWrapper)
</div>
@endif