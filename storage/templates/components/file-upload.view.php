<?php

$name = $name ?? '';
$id = $id ?? ($name !== '' ? $name : uniqid('file-upload-'));
$multiple = $multiple ?? false;
$accept = $accept ?? '*/*';
$required = $required ?? false;
$disabled = $disabled ?? false;
$maxSize = $maxSize ?? null;
$allowedExtensions = $allowedExtensions ?? [];
$error = $error ?? null;
$label = $label ?? 'Choisir un fichier';
$multipleLabel = $multipleLabel ?? 'Choisir des fichiers';
$preview = $preview ?? true;
$attributes = $attributes ?? [];
$currentImage = $currentImage ?? null;
$currentImageSrc = $currentImageSrc ?? null; // expression Alpine réactive, prioritaire sur currentImage
$onFileSelect = $onFileSelect ?? ''; // expression Alpine exécutée après sélection/drop, ex: appel à un store
// Échappement centralisé pour tout ce qui va dans le HTML
$e = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
?>
<?php
$alpineConfig = json_encode([
    'multiple' => $multiple,
    'disabled' => $disabled,
    'preview' => $preview,
    'maxSize' => $maxSize,
    'allowedExtensions' => $allowedExtensions,
    'labels' => [
        'single' => $label,
        'multiple' => $multipleLabel,
    ],
], JSON_HEX_APOS | JSON_HEX_QUOT);
?>
<div x-data="fileUpload({{ $alpineConfig }})" class="file-upload w-full">
    <div class="flex items-center gap-4 rounded-xl border border-slate-200 bg-white p-4
                dark:border-slate-700 dark:bg-slate-800">

        @if ($currentImageSrc || $currentImage)
        <div class="flex-shrink-0" x-show="files.length === 0" x-cloak>
            <img
                @if ($currentImageSrc)
                    :src="({{ $currentImageSrc }}) || '{{ $e($currentImage) }}'"
                @else
                    src="{{ $e($currentImage) }}"
                @endif
                alt="Aperçu actuel"
                class="h-16 w-16 rounded-full object-cover ring-2 ring-slate-200 dark:ring-slate-600">
        </div>
        @endif

        <label for="{{ $e($id) }}" class="group relative flex flex-1 items-center justify-between gap-4 rounded-lg border border-dashed
                   border-slate-300 bg-slate-50 px-4 py-3 cursor-pointer transition-colors duration-200
                   hover:border-indigo-400 hover:bg-indigo-50/60
                   focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2
                   dark:border-slate-600 dark:bg-slate-900/40 dark:hover:border-indigo-500 dark:hover:bg-slate-800
                   dark:focus-visible:ring-offset-slate-900" :class="{
                'border-indigo-500 bg-indigo-50 dark:bg-indigo-950/30 dark:border-indigo-500': dragover,
                'opacity-50 cursor-not-allowed pointer-events-none': disabled
            }" @dragover.prevent="if (!disabled) dragover = true" @dragleave.prevent="dragover = false"
            @drop.prevent="dragover = false; handleDrop($event); {{ $onFileSelect }}" tabindex="0" role="button"
            @keydown.enter.prevent="$refs.input.click()" @keydown.space.prevent="$refs.input.click()">

            <input x-ref="input" type="file" name="{{ $e($name) }}{{ $multiple ? '[]' : '' }}" id="{{ $e($id) }}"
                accept="{{ $e($accept) }}" {{ $multiple ? 'multiple' : '' }} {{ $required ? 'required' : '' }} {{
                $disabled ? 'disabled' : '' }} class="sr-only" @change="handleFileSelect($event); {{ $onFileSelect }}" @foreach ($attributes
                as $key=>$value)
            @if (preg_match('/^[a-zA-Z_:][a-zA-Z0-9_:.-]*$/', (string) $key))
            {{ $e($key) }}="{{ $e($value) }}"
            @endif
            @endforeach
            >

            <div class="flex min-w-0 flex-col gap-0.5">
                <span class="text-sm font-medium text-slate-700 dark:text-slate-200" x-text="message"></span>
                <span class="text-xs text-slate-400 dark:text-slate-500">Glissez-déposez un fichier ici</span>
                @if ($maxSize || $allowedExtensions)
                <span class="text-[11px] text-slate-400 dark:text-slate-500">
                    @if ($maxSize) Max {{ $e($maxSize) }} MB @endif
                    @if ($maxSize && $allowedExtensions) &middot; @endif
                    @if ($allowedExtensions) {{ $e(implode(', ', $allowedExtensions)) }} @endif
                </span>
                @endif
            </div>

            <span class="inline-flex flex-shrink-0 items-center whitespace-nowrap rounded-lg bg-indigo-600 px-4 py-2
                         text-sm font-semibold leading-none text-white shadow-sm transition-colors duration-200
                         group-hover:bg-indigo-700
                         dark:bg-indigo-500 dark:group-hover:bg-indigo-400">
                Parcourir
            </span>
        </label>
    </div>

    <ul x-show="preview && files.length > 0" class="mt-3 flex flex-col gap-2" x-cloak>
        <template x-for="(file, index) in files" :key="file.name + file.size">
            <li class="flex items-center justify-between gap-3 rounded-lg border border-slate-200 bg-white px-3 py-2 shadow-sm
                       dark:border-slate-700 dark:bg-slate-800">
                <div class="flex min-w-0 items-center gap-3">
                    <template x-if="isImage(file)">
                        <img :src="previewUrl(file)" :alt="file.name"
                            class="h-10 w-10 flex-shrink-0 rounded-md object-cover ring-1 ring-slate-200 dark:ring-slate-600">
                    </template>
                    <template x-if="!isImage(file)">
                        <span class="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-md bg-slate-100 text-slate-400
                                     dark:bg-slate-700 dark:text-slate-300">
                            <svg class="h-5 w-5" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"
                                fill="currentColor" aria-hidden="true">
                                <path fill-rule="evenodd"
                                    d="M4 3a2 2 0 00-2 2v10a2 2 0 002 2h12a2 2 0 002-2V5a2 2 0 00-2-2H4zm12 12H4V5h12v10zm-8-5a1 1 0 100 2h4a1 1 0 100-2H8z"
                                    clip-rule="evenodd" />
                            </svg>
                        </span>
                    </template>

                    <div class="min-w-0 flex flex-col">
                        <span class="truncate text-sm font-medium text-slate-700 dark:text-slate-200"
                            x-text="file.name"></span>
                        <span class="text-xs text-slate-400 dark:text-slate-500" x-text="formatSize(file.size)"></span>
                    </div>
                </div>

                <button type="button" class="flex h-7 w-7 flex-shrink-0 items-center justify-center rounded-full text-slate-400 transition-colors
                           hover:bg-red-50 hover:text-red-500
                           dark:text-slate-500 dark:hover:bg-red-500/10 dark:hover:text-red-400"
                    aria-label="Retirer le fichier" @click="removeFile(index)">
                    <svg class="h-4 w-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor"
                        aria-hidden="true">
                        <path fill-rule="evenodd"
                            d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z"
                            clip-rule="evenodd" />
                    </svg>
                </button>
            </li>
        </template>
    </ul>

    @if ($error)
    <p class="mt-2 text-sm font-medium text-red-600 dark:text-red-400" role="alert">{{ $e($error) }}</p>
    @endif
</div>

<script>
    // Défini une seule fois même si le composant apparaît plusieurs fois sur la page
    if (typeof window.fileUpload === 'undefined') {
        const previewCache = new WeakMap();

        const getPreviewUrl = (file) => {
            if (!file.type.startsWith('image/')) return null;
            if (!previewCache.has(file)) {
                previewCache.set(file, URL.createObjectURL(file));
            }
            return previewCache.get(file);
        };

        const revokePreviewUrl = (file) => {
            if (previewCache.has(file)) {
                URL.revokeObjectURL(previewCache.get(file));
                previewCache.delete(file);
            }
        };
        window.fileUpload = function (config) {
            const { multiple, disabled, preview, maxSize, allowedExtensions, labels } = config;

            return {
                files: [],
                dragover: false,
                disabled,
                preview,
                message: multiple ? labels.multiple : labels.single,
                validate(file) {
                    if (allowedExtensions.length > 0) {
                        const ext = '.' + file.name.split('.').pop().toLowerCase();
                        if (!allowedExtensions.includes(ext)) {
                            return `« ${file.name} » : extension non autorisée`;
                        }
                    }
                    if (maxSize && file.size > maxSize * 1024 * 1024) {
                        return `« ${file.name} » : fichier trop volumineux (max ${maxSize} MB)`;
                    }
                    return null;
                },

                filterValid(fileList) {
                    const errors = [];
                    const valid = Array.from(fileList).filter(file => {
                        const err = this.validate(file);
                        if (err) errors.push(err);
                        return !err;
                    });
                    if (errors.length) Toaster.warning(errors.join('\n'));
                    return valid;
                },

                // Reconstruit un vrai FileList sur l'<input> pour que ce qui est
                // affiché corresponde exactement à ce qui sera soumis avec le formulaire.
                syncInputFiles() {
                    const dt = new DataTransfer();
                    this.files.forEach(file => dt.items.add(file));
                    this.$refs.input.files = dt.files;
                },

                isImage(file) {
                    return file.type.startsWith('image/');
                },

                previewUrl(file) {
                    return getPreviewUrl(file);
                },

                setFiles(fileList) {
                    const valid = this.filterValid(fileList);
                    const newFiles = multiple ? [...this.files, ...valid] : valid.slice(0, 1);

                    // Révoque les URLs des fichiers qui sortent de la sélection
                    // (important en mode single : l'ancien fichier est remplacé)
                    this.files
                        .filter(f => !newFiles.includes(f))
                        .forEach(revokePreviewUrl);

                    this.files = newFiles;
                    this.syncInputFiles();
                    this.updateMessage();
                },

                removeFile(index) {
                    revokePreviewUrl(this.files[index]);
                    this.files.splice(index, 1);
                    this.syncInputFiles();
                    this.updateMessage();
                },

                handleFileSelect(event) {
                    if (this.disabled) return;
                    this.setFiles(event.target.files);
                },

                handleDrop(event) {
                    if (this.disabled) return;
                    this.setFiles(event.dataTransfer.files);
                },

                updateMessage() {
                    this.message = this.files.length > 0
                        ? `${this.files.length} fichier(s) sélectionné(s)`
                        : (multiple ? labels.multiple : labels.single);
                },

                // Vide la sélection courante (fichiers + aperçus + <input>),
                // à appeler depuis 'onFileSelect' après un upload immédiat
                // réussi vers un store, pour permettre de resélectionner
                // le même fichier ensuite (équivalent de
                // $event.target.value = '' sur un <input> brut).
                reset() {
                    this.files.forEach(revokePreviewUrl);
                    this.files = [];
                    this.$refs.input.value = '';
                    this.updateMessage();
                },

                formatSize(bytes) {
                    if (bytes === 0) return '0 B';
                    const k = 1024;
                    const sizes = ['B', 'KB', 'MB', 'GB'];
                    const i = Math.floor(Math.log(bytes) / Math.log(k));
                    return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
                }
            };
        };
    }
</script>