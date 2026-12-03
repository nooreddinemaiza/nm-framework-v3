<?php
$base = 'cursor-pointer inline-flex items-center justify-center gap-2 rounded-lg px-4 py-2 text-sm font-medium '
    . 'transition-colors duration-150 focus-visible:outline-none focus-visible:ring-2 '
    . 'focus-visible:ring-offset-2 disabled:opacity-50 disabled:pointer-events-none '
    . 'dark:focus-visible:ring-offset-slate-900';
$variants = [
    // --- couleurs génériques -------------------------------------------------
    'primary' => "$base shadow-sm text-white bg-indigo-600 hover:bg-indigo-700 focus-visible:ring-indigo-500 dark:bg-indigo-500 dark:hover:bg-indigo-400",
    'secondary' => "$base shadow-sm text-slate-700 bg-slate-100 hover:bg-slate-200 focus-visible:ring-slate-400 dark:text-slate-200 dark:bg-slate-700 dark:hover:bg-slate-600",
    'success' => "$base shadow-sm text-white bg-emerald-600 hover:bg-emerald-700 focus-visible:ring-emerald-500 dark:bg-emerald-500 dark:hover:bg-emerald-400",
    'danger' => "$base shadow-sm text-white bg-red-600 hover:bg-red-700 focus-visible:ring-red-500 dark:bg-red-500 dark:hover:bg-red-400",
    'ghost' => "$base bg-transparent text-slate-600 hover:bg-slate-100 hover:text-slate-900 focus-visible:ring-slate-400 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-white",
    'outline' => "$base border border-slate-300 bg-transparent text-slate-700 hover:bg-slate-50 focus-visible:ring-slate-400 dark:border-slate-600 dark:text-slate-200 dark:hover:bg-slate-800",
    'teal' => "$base shadow-sm text-white bg-teal-600 hover:bg-teal-700 focus-visible:ring-teal-500 dark:bg-teal-500 dark:hover:bg-teal-400",
    'indigo' => "$base bg-indigo-50 text-indigo-700 hover:bg-indigo-100 focus-visible:ring-indigo-500 dark:bg-indigo-500/10 dark:text-indigo-400 dark:hover:bg-indigo-500/20",

    // --- raccourcis "métier" ---------------------------------------------------
    'link' => "cursor-pointer inline-flex items-center gap-1 text-sm font-medium p-0 h-auto text-indigo-600 hover:text-indigo-700 underline-offset-4 hover:underline transition-colors duration-150 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 dark:text-indigo-400 dark:hover:text-indigo-300 dark:focus-visible:ring-offset-slate-900",
    'save' => "$base shadow-sm text-white bg-emerald-600 hover:bg-emerald-700 focus-visible:ring-emerald-500 dark:bg-emerald-500 dark:hover:bg-emerald-400",
    'delete' => "$base shadow-sm text-white bg-red-600 hover:bg-red-700 focus-visible:ring-red-500 dark:bg-red-500 dark:hover:bg-red-400",
    'cancel' => "$base bg-transparent text-slate-600 hover:bg-slate-100 hover:text-slate-900 focus-visible:ring-slate-400 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-white",
    'submit' => "$base shadow-sm text-white bg-indigo-600 hover:bg-indigo-700 focus-visible:ring-indigo-500 dark:bg-indigo-500 dark:hover:bg-indigo-400",
    'login' => "$base shadow-sm text-white bg-indigo-600 hover:bg-indigo-700 focus-visible:ring-indigo-500 dark:bg-indigo-500 dark:hover:bg-indigo-400",
    'logout' => "$base border border-slate-300 bg-transparent text-slate-700 hover:bg-slate-50 focus-visible:ring-slate-400 dark:border-slate-600 dark:text-slate-200 dark:hover:bg-slate-800",
    'edit' => "$base border border-indigo-300 bg-transparent text-indigo-700 hover:bg-indigo-50 focus-visible:ring-indigo-500 dark:border-indigo-500/40 dark:text-indigo-400 dark:hover:bg-indigo-500/10",
    'confirm' => "$base shadow-sm text-white bg-emerald-600 hover:bg-emerald-700 focus-visible:ring-emerald-500 dark:bg-emerald-500 dark:hover:bg-emerald-400",
    'back' => "$base bg-transparent text-slate-600 hover:bg-slate-100 hover:text-slate-900 focus-visible:ring-slate-400 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-white",
    'download' => "$base shadow-sm text-white bg-teal-600 hover:bg-teal-700 focus-visible:ring-teal-500 dark:bg-teal-500 dark:hover:bg-teal-400",
    'add' => "$base bg-emerald-50 text-emerald-700 hover:bg-emerald-100 focus-visible:ring-emerald-500 dark:bg-emerald-500/10 dark:text-emerald-400 dark:hover:bg-emerald-500/20",
    'warning' => "$base shadow-sm text-white bg-amber-500 hover:bg-amber-600 focus-visible:ring-amber-400 dark:bg-amber-500 dark:hover:bg-amber-400 dark:text-slate-900",

    'activate' => "$base shadow-sm text-white bg-emerald-600 hover:bg-emerald-700 focus-visible:ring-emerald-500 dark:bg-emerald-500 dark:hover:bg-emerald-400",
    'deactivate' => "$base border border-slate-300 bg-transparent text-slate-600 hover:bg-slate-50 focus-visible:ring-slate-400 dark:border-slate-600 dark:text-slate-300 dark:hover:bg-slate-800",
    'approve' => "$base shadow-sm text-white bg-emerald-600 hover:bg-emerald-700 focus-visible:ring-emerald-500 dark:bg-emerald-500 dark:hover:bg-emerald-400",
    'demand' => "$base shadow-sm text-white bg-emerald-600 hover:bg-emerald-700 focus-visible:ring-emerald-500 dark:bg-emerald-500 dark:hover:bg-emerald-400",
    'reject' => "$base shadow-sm text-white bg-red-600 hover:bg-red-700 focus-visible:ring-red-500 dark:bg-red-500 dark:hover:bg-red-400",
    'suspend' => "$base shadow-sm text-white bg-orange-500 hover:bg-orange-600 focus-visible:ring-orange-400 dark:bg-orange-500 dark:hover:bg-orange-400",
    'restore' => "$base border border-teal-300 bg-transparent text-teal-700 hover:bg-teal-50 focus-visible:ring-teal-500 dark:border-teal-500/40 dark:text-teal-400 dark:hover:bg-teal-500/10",
    'archive' => "$base bg-slate-50 text-slate-600 hover:bg-slate-100 focus-visible:ring-slate-400 dark:bg-slate-800 dark:text-slate-300 dark:hover:bg-slate-700",
    'duplicate' => "$base bg-sky-50 text-sky-700 hover:bg-sky-100 focus-visible:ring-sky-500 dark:bg-sky-500/10 dark:text-sky-400 dark:hover:bg-sky-500/20",
    'export' => "$base shadow-sm text-white bg-teal-600 hover:bg-teal-700 focus-visible:ring-teal-500 dark:bg-teal-500 dark:hover:bg-teal-400",
    'import' => "$base shadow-sm text-white bg-violet-600 hover:bg-violet-700 focus-visible:ring-violet-500 dark:bg-violet-500 dark:hover:bg-violet-400",
    'refresh' => "$base bg-transparent text-slate-600 hover:bg-slate-100 hover:text-slate-900 focus-visible:ring-slate-400 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-white",

    // --- nouveaux raccourcis (alignés sur les icônes Svg) ----------------------
    'permissions' => "$base border border-violet-300 bg-transparent text-violet-700 hover:bg-violet-50 focus-visible:ring-violet-500 dark:border-violet-500/40 dark:text-violet-400 dark:hover:bg-violet-500/10",
    'list' => "$base border border-slate-300 bg-transparent text-slate-700 hover:bg-slate-50 focus-visible:ring-slate-400 dark:border-slate-600 dark:text-slate-200 dark:hover:bg-slate-800",
    'view' => "$base bg-sky-50 text-sky-700 hover:bg-sky-100 focus-visible:ring-sky-500 dark:bg-sky-500/10 dark:text-sky-400 dark:hover:bg-sky-500/20",
];
$size = $size ?? null;
$sizes = [
    'xs' => 'btn-xs',
    'sm' => 'btn-sm',
    'md' => '',
    'lg' => 'btn-lg',
    'xl' => 'btn-xl',
];
// $class peut contenir soit le nom d'une variante, soit des classes
// personnalisées qui remplacent entièrement celles de la variante. Quand
// il est vide (valeur par défaut posée par Component), on retombe sur
// $variant — avant, '' ?? ... ne retombait jamais sur la variante.
$requestedClass = trim((string) ($class ?? ''));
$variantClass = $variants[$requestedClass]
    ?? ($requestedClass !== '' ? $requestedClass : ($variants[$variant ?? 'primary'] ?? $variants['primary']));

$sizeClass = $sizes[$size] ?? $sizes['md'];

// expression Alpine (ex: "submitting") qui pointe vers une variable du parent
$loadingExpr = $loadingExpr ?? 'false';
$hasLoading = $loadingExpr !== 'false';

// libellés par défaut selon la variante, si aucun $label n'est fourni
$defaultLabels = [
    'save' => 'Enregistrer',
    'delete' => 'Supprimer',
    'cancel' => 'Annuler',
    'submit' => 'Envoyer',
    'login' => 'Se connecter',
    'logout' => 'Se déconnecter',
    'edit' => 'Modifier',
    'confirm' => 'Confirmer',
    'back' => 'Retour',
    'download' => 'Télécharger',
    'add' => 'Ajouter',
    'demand' => 'Demander',

    'activate' => 'Activer',
    'deactivate' => 'Désactiver',
    'approve' => 'Approuver',
    'reject' => 'Rejeter',
    'suspend' => 'Suspendre',
    'restore' => 'Restaurer',
    'archive' => 'Archiver',
    'duplicate' => 'Dupliquer',
    'export' => 'Exporter',
    'import' => 'Importer',
    'refresh' => 'Actualiser',
    'permissions' => 'Permissions',
    'list' => 'Liste',
    'view' => 'Voir',
];

$label = $label ?? ($defaultLabels[$variant] ?? 'Valider');
$title = $title ?? '';
$defaultLoadingLabels = [
    'save' => 'Enregistrement...',
    'delete' => 'Suppression...',
    'submit' => 'Envoi...',
    'demand' => 'En progrès...',
    'login' => 'Connexion...',
    'activate' => 'Activation...',
    'deactivate' => 'Désactivation...',
    'approve' => 'Approbation...',
    'reject' => 'Rejet...',
    'suspend' => 'Suspension...',
    'restore' => 'Restauration...',
    'archive' => 'Archivage...',
    'duplicate' => 'Duplication...',
    'export' => 'Export...',
    'import' => 'Import...',
    'refresh' => 'Actualisation...',
];

$loadingLabel = $loadingLabel ?? ($defaultLoadingLabels[$variant] ?? 'Chargement...');
$parentClass = $parentClass ?? $parent_class ?? '';

// --- Icône ---------------------------------------------------------------
// Priorité : slot <x-slot:icon> > icône résolue par Button::resolveIcon()
// (nom Svg, tableau de paramètres, path, composant, HTML brut ou icône par
// défaut de la variante).
$iconHtml = $hasSlot('icon') ? $getSlot('icon') : ($iconHtml ?? '');
$iconPosition = ($iconPosition ?? 'left') === 'right' ? 'right' : 'left';
$iconOnly = (bool) ($iconOnly ?? false);


// Pendant le chargement, le spinner remplace l'icône (sinon bouton "élargi").
if ($iconHtml !== '' && $hasLoading) {
    $iconHtml = '<span x-show="!(' . $loadingExpr . ')" class="contents">' . $iconHtml . '</span>';
}
$iconLeft = $iconPosition === 'left' ? $iconHtml : '';
$iconRight = $iconPosition === 'right' ? $iconHtml : '';

// Bouton icône seule : carré, et libellé exposé en aria-label.
$ariaLabel = $iconOnly ? ($title !== '' ? $title : $label) : '';
$iconOnlyClass = $iconOnly ? '!px-2' : '';

?>
@if($parentClass !== '')
<div class="{{ $parentClass }}">
    @endif
    <button {{ $id ?? false ? "id='{$id}'" : "" }} type="{{ $type ?? 'button' }}" 
        {!! $show ?? false ? "x-show='$show'" : "" !!} 
        {!! $click ?? false ? "@click={$click}" : "" !!} 
        x-bind:disabled="{{ $loadingExpr }}"
        {!! $xShow ?? false ? "x-show='{$xShow}'" : "" !!} @foreach ($attributes as $attrName=>$attrValue)
        {{ $attrName }}="{{ $attrValue }}"
        @endforeach
        class="{{ $variantClass }} {{ $sizeClass }} {{ $iconOnlyClass }} {{ $subClass ?? '' }}"
        @if($events ?? false)
        @foreach($events as $eventName => $eventAction)
        {{ $eventName }}="{{ $eventAction }}"
        @endforeach
        @endif
        @if($title)
        title="{{$title}}"
        @endif
        @if($ariaLabel !== '')
        aria-label="{{ $ariaLabel }}"
        @endif
        >
        @if($hasLoading)
        <svg x-show="{{ $loadingExpr }}" x-cloak class="spinner spinner-white spinner-xs" viewBox="0 0 24 24"
            fill="none">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
        </svg>
        @endif
        @if(!empty($html))
        {!! $iconLeft . $html . $iconRight !!}
        @elseif($iconOnly)
        {!! $iconHtml !!}
        @else
        {!! $iconLeft !!}
        <span x-text="{{ $loadingExpr }} ? '{{ $loadingLabel }}' : '{{  $label }}'"></span>
        {!! $iconRight !!}
        @endif
    </button>

    @if($parentClass !== '')
</div>
@endif