<?php
$name = $name ?? '';
$value = $value ?? '';
$checked = $checked ?? false;
$label = $label ?? $value;
$required = $required ?? false;
$disabled = $disabled ?? false;
$error = $error ?? null;
$id = $id ?? 'radio_' . $name . '_' . md5($value);
?>
<div class="form-group radio-group">
    <label class="radio-label {{ $disabled ? ' cursor-not-allowed' : '' }}">
        <input type="radio" name="{{ $name }}" value="{{ $value }}" id="{{ $id }}" {{ $checked ? 'checked' : '' }} {{
            $required ? 'required' : '' }} {{ $disabled ? 'disabled' : '' }}
            class="radio-input {{ $error ? 'is-invalid' : '' }} {{ $disabled ? ' cursor-not-allowed' : '' }}" @foreach
            ($attributes ?? [] as $key=> $value)
        {{ $key }}="{{ $value }}"
        @endforeach
        {{ ($xModel ?? '' ) ? "x-model=$xModel" : "" }}
        >
        <span class="radio-label-text">{{ $label }}</span>
    </label>

    @if ($error)
    <p class="form-error">{{ $error }}</p>
    @endif
</div>