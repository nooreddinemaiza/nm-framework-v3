<?php

// Déclaration des variables avec valeurs par défaut
$store = $store ?? null;
$inputId = $id ?? ('input-' . substr(md5($name), 0, 8));
$errorList = [];
if (isset($error)) {
    if (is_array($error)) {
        $errorList = array_values(array_filter($error));
    } elseif (is_string($error) && $error !== '') {
        $errorList = [$error];
    }
}
$hasError = count($errorList) > 0;
// Active la présence permanente de la section erreur dans le DOM (exploitable par Alpine/JS).
// Par défaut désactivé => comportement 100% identique à l'ancienne version (statique côté PHP).
$errorSectionAvailable = $alpineErrors ?? false;
$isPassword = $type === 'password';
$actualType = $isPassword ? 'password' : $type;
$autoIcons = [
    'email' => '<path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75v10.5a2.25 2.25 0 01-2.25 2.25h-15a2.25 2.25 0 01-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25m19.5 0v.243a2.25 2.25 0 01-1.07 1.916l-7.5 4.615a2.25 2.25 0 01-2.36 0L3.32 8.91a2.25 2.25 0 01-1.07-1.916V6.75" />',
    'username' => '<path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0zM4.501 20.118a7.5 7.5 0 0114.998 0A17.933 17.933 0 0112 21.75c-2.676 0-5.216-.584-7.499-1.632z" />',
    'text' => '<path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0zM4.501 20.118a7.5 7.5 0 0114.998 0A17.933 17.933 0 0112 21.75c-2.676 0-5.216-.584-7.499-1.632z" />',
    'password' => '<path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z" />',
    'tel' => '<path stroke-linecap="round" stroke-linejoin="round" d="M2.25 6.75c0 8.284 6.716 15 15 15h2.25a2.25 2.25 0 002.25-2.25v-1.372c0-.516-.351-.966-.852-1.091l-4.423-1.106c-.44-.11-.902.055-1.173.417l-.97 1.293c-.282.376-.769.542-1.21.38a12.035 12.035 0 01-7.143-7.143c-.162-.441.004-.928.38-1.21l1.293-.97c.363-.271.527-.734.417-1.173L6.963 3.102a1.125 1.125 0 00-1.091-.852H4.5A2.25 2.25 0 002.25 4.5v2.25z" />',
    'phone' => '<path stroke-linecap="round" stroke-linejoin="round" d="M2.25 6.75c0 8.284 6.716 15 15 15h2.25a2.25 2.25 0 002.25-2.25v-1.372c0-.516-.351-.966-.852-1.091l-4.423-1.106c-.44-.11-.902.055-1.173.417l-.97 1.293c-.282.376-.769.542-1.21.38a12.035 12.035 0 01-7.143-7.143c-.162-.441.004-.928.38-1.21l1.293-.97c.363-.271.527-.734.417-1.173L6.963 3.102a1.125 1.125 0 00-1.091-.852H4.5A2.25 2.25 0 002.25 4.5v2.25z" />',
    'search' => '<path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z" />',
    'url' => '<path stroke-linecap="round" stroke-linejoin="round" d="M13.19 8.688a4.5 4.5 0 011.242 7.244l-4.5 4.5a4.5 4.5 0 01-6.364-6.364l1.757-1.757m13.35-.622l1.757-1.757a4.5 4.5 0 00-6.364-6.364l-4.5 4.5a4.5 4.5 0 001.242 7.244" />',
    'date' => '<path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5" />',
];
$resolvedIcon = null;
if (array_key_exists('icon', get_defined_vars()) && isset($icon)) {
    $resolvedIcon = $icon === false ? null : $icon;
} else {
    $key = strtolower($name);
    if (isset($autoIcons[$key])) {
        $resolvedIcon = $autoIcons[$key];
    } elseif (isset($autoIcons[$type])) {
        $resolvedIcon = $autoIcons[$type];
    }
}
$hasIcon = $resolvedIcon !== null;
// côté droit : toggle password OU icône erreur (mutuellement exclusifs) — utilisé uniquement
// dans la branche statique (error_sec_available = false)
$hasRightSlot = $isPassword || $hasError;
// x-data n'est nécessaire que si on a un champ password (toggle) et/ou la section erreur réactive
$needsAlpineData = $isPassword || $errorSectionAvailable;
// Définition des longueurs minimales et maximales si spécifiées
$minLength = $minlength ?? $min ?? null;
$maxLength = $maxlength ?? $max ?? null;
// Chemin vers les erreurs dans le store (si store fourni et errorSectionAvailable)
$errorStorePath = null;
if ($errorSectionAvailable && !empty($store)) {
    $errorStorePath = $store . '.errors';
}
?>
<div class="{{$parent_class ?? ''}}"

@if ($needsAlpineData) x-data="{
    @if ($isPassword) showPassword: false, 
    @endif
    @if ($errorSectionAvailable)
            @if ($errorStorePath)
                get errors() { errors = $store.{{ $errorStorePath }}@if($id){{ ".$id" }}@endif ?? [];
                        const newList = Array.isArray(errors)
                                        ? errors.filter(Boolean)
                                        : errors
                                            ? [errors]
                                            : [];
                        return newList },
                get hasError() { return this.errors.length > 0 },
                setErrors(list) {
                   const newList = Array.isArray(list)
                        ? list.filter(Boolean)
                        : list
                            ? [list]
                            : [];
                    $store.{{ $errorStorePath }} = newList;
                },
                clearErrors() { $store.{{ $errorStorePath }} = []; }
            @else
                errors: {{ json_encode($errorList) }},
                get hasError() { return this.errors.length > 0 },
                setErrors(list) { this.errors = Array.isArray(list) ? list.filter(Boolean) : (list ? [list] : []) },
                clearErrors() { this.errors = [] }
            @endif
    @endif
    }" 
@endif 
@if ($errorSectionAvailable) x-init="window.addEventListener('input-errors:{{ $inputId }}', (e) => setErrors(e.detail))"
    @endif
    @foreach ($parentAttributes ?? [] as $attrName=> $attrValue)
    {{ $attrName }}="{{ $attrValue }}"
    @endforeach
    >
    @if ($label !== '')
    <label for="{{ $inputId }}" class="label {{ $required ? 'label-required' : '' }}">
        {{ $label }}
    </label>
    @endif
    <div class="input-group" style="position: relative;">
        @if ($hasIcon)
        <div class="input-group-icon">
            @if(!empty($icon))
            {!! $icon !!}
            @else
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5"
                stroke="currentColor" class="h-4 w-4">
                {!! $resolvedIcon !!}
            </svg>
            @endif
        </div>
        @endif
        <input @if ($isPassword) x-bind:type="showPassword ? 'text' : 'password'" @else type="{{ $actualType }}" @endif
            id="{{ $inputId }}" name="{{ $name }}" @if(!empty($value)) value="{{$value}}" @endif {{ ($xModel ?? '' )
            ? " x-model=$xModel" : "" }} placeholder="{{ $placeholder }}" @if ($minLength !==null)
            minlength="{{ $minLength }}" @endif @if ($maxLength !==null) maxlength="{{ $maxLength }}" @endif @if
            ($required) required @endif @if ($disabled) disabled @endif @foreach ($attributes as $attrName=> $attrValue)
        {{ $attrName }}="{{ $attrValue }}"
        @endforeach

        @if ($hasError) aria-invalid="true" aria-describedby="{{ $inputId }}-error"
        @endif
        class="{{ $hasError ? 'input-error' : 'input' }}"
        style="{{ $hasIcon ? 'padding-left: 2.5rem;' : '' }} {{ $hasRightSlot ? 'padding-right: 2.5rem;' : '' }}"

        @if ($errorSectionAvailable)
        x-bind:aria-invalid="hasError ? 'true' : null"
        x-bind:aria-describedby="hasError ? '{{ $inputId }}-error' : null"
        x-bind:class="hasError ? 'input-error' : 'input'"
        x-bind:style="{
        paddingLeft: {{ $hasIcon ? 'true' : 'false' }} ? '2.5rem' : undefined,
        paddingRight: ({{ $isPassword ? 'true' : 'false' }} || hasError) ? '2.5rem' : undefined
        }"

        @endif
        >
        @if ($errorSectionAvailable)
        <div class="input-group-icon-right" style="pointer-events: none;"
            x-show="{{ $isPassword ? 'true' : 'false' }} || hasError">
            @if ($isPassword)
            <template x-if="!hasError">
                <button type="button" @click="showPassword = !showPassword"
                    style="pointer-events: auto; cursor: pointer; background: none; border: none;"
                    :aria-label="showPassword ? 'Masquer le mot de passe' : 'Afficher le mot de passe'">
                    <svg x-show="!showPassword" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"
                        fill="currentColor" class="h-5 w-5">
                        <path d="M10 12.5a2.5 2.5 0 100-5 2.5 2.5 0 000 5z" />
                        <path fill-rule="evenodd"
                            d="M.664 10.59a1.651 1.651 0 010-1.186A10.004 10.004 0 0110 3c4.257 0 7.893 2.66 9.336 6.41.147.381.147.804 0 1.186A10.004 10.004 0 0110 17c-4.257 0-7.893-2.66-9.336-6.41zM14 10a4 4 0 11-8 0 4 4 0 018 0z"
                            clip-rule="evenodd" />
                    </svg>
                    <svg x-show="showPassword" x-cloak xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"
                        fill="currentColor" class="h-5 w-5">
                        <path fill-rule="evenodd"
                            d="M3.28 2.22a.75.75 0 00-1.06 1.06l14.5 14.5a.75.75 0 101.06-1.06l-1.745-1.745a10.029 10.029 0 003.3-4.38 1.651 1.651 0 000-1.185A10.004 10.004 0 009.999 3a9.956 9.956 0 00-4.744 1.194L3.28 2.22zM7.752 6.69l1.092 1.092a2.5 2.5 0 013.374 3.373l1.091 1.092a4 4 0 00-5.557-5.557z"
                            clip-rule="evenodd" />
                        <path
                            d="M10.748 13.93l2.523 2.523a9.987 9.987 0 01-3.27.547c-4.258 0-7.894-2.66-9.337-6.41a1.651 1.651 0 010-1.186A10.007 10.007 0 012.839 6.02L6.07 9.252a4 4 0 004.678 4.678z" />
                    </svg>
                </button>
            </template>
            @endif
            <template x-if="hasError">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                    stroke-width="2" class="h-5 w-5" style="color: rgb(var(--red-500));" aria-hidden="true">
                    <!-- Cercle -->
                    <circle cx="12" cy="12" r="9" />
                    <!-- X -->
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 9l6 6M15 9l-6 6" />
                </svg>
            </template>
        </div>

        @elseif ($isPassword)
        <button type="button" @click="showPassword = !showPassword" class="input-group-icon-right"
            style="pointer-events: auto; cursor: pointer; background: none; border: none;"
            :aria-label="showPassword ? 'Masquer le mot de passe' : 'Afficher le mot de passe'">
            <svg x-show="!showPassword" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor"
                class="h-5 w-5">
                <path d="M10 12.5a2.5 2.5 0 100-5 2.5 2.5 0 000 5z" />
                <path fill-rule="evenodd"
                    d="M.664 10.59a1.651 1.651 0 010-1.186A10.004 10.004 0 0110 3c4.257 0 7.893 2.66 9.336 6.41.147.381.147.804 0 1.186A10.004 10.004 0 0110 17c-4.257 0-7.893-2.66-9.336-6.41zM14 10a4 4 0 11-8 0 4 4 0 018 0z"
                    clip-rule="evenodd" />
            </svg>
            <svg x-show="showPassword" x-cloak xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"
                fill="currentColor" class="h-5 w-5">
                <path fill-rule="evenodd"
                    d="M3.28 2.22a.75.75 0 00-1.06 1.06l14.5 14.5a.75.75 0 101.06-1.06l-1.745-1.745a10.029 10.029 0 003.3-4.38 1.651 1.651 0 000-1.185A10.004 10.004 0 009.999 3a9.956 9.956 0 00-4.744 1.194L3.28 2.22zM7.752 6.69l1.092 1.092a2.5 2.5 0 013.374 3.373l1.091 1.092a4 4 0 00-5.557-5.557z"
                    clip-rule="evenodd" />
                <path
                    d="M10.748 13.93l2.523 2.523a9.987 9.987 0 01-3.27.547c-4.258 0-7.894-2.66-9.337-6.41a1.651 1.651 0 010-1.186A10.007 10.007 0 012.839 6.02L6.07 9.252a4 4 0 004.678 4.678z" />
            </svg>
        </button>

        @elseif ($hasError)
        <div class="input-group-icon-right pointer-events-none">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                stroke-width="2" class="h-5 w-5" style="color: rgb(var(--red-500));" aria-hidden="true">
                <!-- Cercle -->
                <circle cx="12" cy="12" r="9" />
                <!-- X -->
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 9l6 6M15 9l-6 6" />
            </svg>
        </div>

        @endif
    </div>


    @if ($errorSectionAvailable)
    <div x-show="hasError" id="{{ $inputId }}-error">
        <template x-for="(errorMessage, index) in errors" :key="index">
            <p class="field-error-msg" x-text="errorMessage"></p>
        </template>
    </div>

    @if ($help !== '')
    <p class="field-hint" x-show="!hasError">{{ $help }}</p>

    @endif

    @else

    @if ($hasError)
    @foreach ($errorList as $errorMessage)
    <p id="{{ $inputId }}-error" class="field-error-msg">{{ $errorMessage }}</p>
    @endforeach

    @elseif ($help !== '')
    <p class="field-hint">{{ $help }}</p>

    @endif

    @endif
</div>