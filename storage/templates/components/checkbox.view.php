<?php $checkboxId = $id ?? ('checkbox-' . substr(md5($name), 0, 8)); ?>

<div class="flex items-center {{$parent_class ?? ''}}">
    <input type="checkbox" id="{{ $checkboxId }}" name="{{ $name }}" value="{{ $value }}" 
    @if (($required)) 
        required
    @endif 
    @if ($checked) 
        checked 
    @endif 
    @if ($disabled) 
        disabled 
    @endif 
    @foreach ($attributes as $attrName=>$attrValue)
        {{ $attrName }} = "{{ $attrValue }}"
   @endforeach
    class="checkbox {{ $error !== '' ? 'input-error' : '' }}"
    >
    <label for="{{ $checkboxId }}"
        class="label-text mx-3 {{ $disabled ? 'cursor-not-allowed opacity-50' : 'cursor-pointer' }}">
        {{ $label }}
    </label>
</div>

@if ($error !== '')
<p class="field-error-msg">{{ $error }}</p>
@endif