<?php
/**
 * x-badge (chip)
 *
 * Variables attendues :
 *  - $label     (string)  texte affiché
 *  - $variant   (string)  primary|secondary|success|warning|danger|info|active|inactive|pending|draft|archived
 *  - $pill      (bool)    coins complètement arrondis
 *  - $dot       (bool)    pastille de statut (par défaut : auto pour les variantes de statut)
 *  - $removable (bool)    affiche le bouton de suppression (Alpine.js)
 */

$variant   = $variant   ?? 'secondary';
$label     = $label     ?? '';
$pill      = $pill      ?? false;
$removable = $removable ?? false;

$styles = [
    // --- Variantes génériques ---
    'primary' => [
        'badge' => 'bg-indigo-50 text-indigo-700 ring-indigo-600/20 dark:bg-indigo-400/10 dark:text-indigo-300 dark:ring-indigo-400/30',
        'dot'   => 'bg-indigo-500 dark:bg-indigo-400',
        'close' => 'text-indigo-600 hover:bg-indigo-600/20 focus-visible:ring-indigo-500 dark:text-indigo-300 dark:hover:bg-indigo-400/20 dark:focus-visible:ring-indigo-400',
        'auto_dot' => false,
    ],
    'secondary' => [
        'badge' => 'bg-gray-100 text-gray-700 ring-gray-500/20 dark:bg-gray-400/10 dark:text-gray-300 dark:ring-gray-400/30',
        'dot'   => 'bg-gray-500 dark:bg-gray-400',
        'close' => 'text-gray-600 hover:bg-gray-500/20 focus-visible:ring-gray-500 dark:text-gray-300 dark:hover:bg-gray-400/20 dark:focus-visible:ring-gray-400',
        'auto_dot' => false,
    ],
    'success' => [
        'badge' => 'bg-green-50 text-green-700 ring-green-600/20 dark:bg-green-400/10 dark:text-green-300 dark:ring-green-400/30',
        'dot'   => 'bg-green-500 dark:bg-green-400',
        'close' => 'text-green-600 hover:bg-green-600/20 focus-visible:ring-green-500 dark:text-green-300 dark:hover:bg-green-400/20 dark:focus-visible:ring-green-400',
        'auto_dot' => false,
    ],
    'warning' => [
        'badge' => 'bg-amber-50 text-amber-800 ring-amber-600/20 dark:bg-amber-400/10 dark:text-amber-300 dark:ring-amber-400/30',
        'dot'   => 'bg-amber-500 dark:bg-amber-400',
        'close' => 'text-amber-700 hover:bg-amber-600/20 focus-visible:ring-amber-500 dark:text-amber-300 dark:hover:bg-amber-400/20 dark:focus-visible:ring-amber-400',
        'auto_dot' => false,
    ],
    'danger' => [
        'badge' => 'bg-red-50 text-red-700 ring-red-600/20 dark:bg-red-400/10 dark:text-red-300 dark:ring-red-400/30',
        'dot'   => 'bg-red-500 dark:bg-red-400',
        'close' => 'text-red-600 hover:bg-red-600/20 focus-visible:ring-red-500 dark:text-red-300 dark:hover:bg-red-400/20 dark:focus-visible:ring-red-400',
        'auto_dot' => false,
    ],
    'info' => [
        'badge' => 'bg-sky-50 text-sky-700 ring-sky-600/20 dark:bg-sky-400/10 dark:text-sky-300 dark:ring-sky-400/30',
        'dot'   => 'bg-sky-500 dark:bg-sky-400',
        'close' => 'text-sky-600 hover:bg-sky-600/20 focus-visible:ring-sky-500 dark:text-sky-300 dark:hover:bg-sky-400/20 dark:focus-visible:ring-sky-400',
        'auto_dot' => false,
    ],

    // --- Variantes de statut (pastille affichée automatiquement) ---
    'active' => [
        'badge' => 'bg-emerald-50 text-emerald-700 ring-emerald-600/20 dark:bg-emerald-400/10 dark:text-emerald-300 dark:ring-emerald-400/30',
        'dot'   => 'bg-emerald-500 dark:bg-emerald-400',
        'close' => 'text-emerald-600 hover:bg-emerald-600/20 focus-visible:ring-emerald-500 dark:text-emerald-300 dark:hover:bg-emerald-400/20 dark:focus-visible:ring-emerald-400',
        'auto_dot' => true,
    ],
    'inactive' => [
        'badge' => 'bg-slate-100 text-slate-500 ring-slate-400/30 dark:bg-slate-500/10 dark:text-slate-400 dark:ring-slate-500/30',
        'dot'   => 'bg-slate-400 dark:bg-slate-500',
        'close' => 'text-slate-500 hover:bg-slate-500/20 focus-visible:ring-slate-400 dark:text-slate-400 dark:hover:bg-slate-500/20 dark:focus-visible:ring-slate-500',
        'auto_dot' => true,
    ],
    'pending' => [
        'badge' => 'bg-yellow-50 text-yellow-800 ring-yellow-600/20 dark:bg-yellow-400/10 dark:text-yellow-300 dark:ring-yellow-400/30',
        'dot'   => 'bg-yellow-500 dark:bg-yellow-400 animate-pulse',
        'close' => 'text-yellow-700 hover:bg-yellow-600/20 focus-visible:ring-yellow-500 dark:text-yellow-300 dark:hover:bg-yellow-400/20 dark:focus-visible:ring-yellow-400',
        'auto_dot' => true,
    ],
    'draft' => [
        'badge' => 'bg-white text-gray-600 ring-gray-300 border-dashed dark:bg-transparent dark:text-gray-400 dark:ring-gray-600',
        'dot'   => 'bg-gray-300 dark:bg-gray-600',
        'close' => 'text-gray-500 hover:bg-gray-500/20 focus-visible:ring-gray-400 dark:text-gray-400 dark:hover:bg-gray-500/20 dark:focus-visible:ring-gray-500',
        'auto_dot' => true,
    ],
    'archived' => [
        'badge' => 'bg-stone-100 text-stone-600 ring-stone-500/20 dark:bg-stone-400/10 dark:text-stone-400 dark:ring-stone-400/30',
        'dot'   => 'bg-stone-400 dark:bg-stone-500',
        'close' => 'text-stone-600 hover:bg-stone-500/20 focus-visible:ring-stone-500 dark:text-stone-400 dark:hover:bg-stone-400/20 dark:focus-visible:ring-stone-400',
        'auto_dot' => true,
    ],
];

$style = $styles[$variant] ?? $styles['secondary'];

// $dot explicite > valeur automatique selon la variante
$dot = isset($dot) ? (bool) $dot : $style['auto_dot'];

$classes = implode(' ', [
    'inline-flex items-center gap-1.5 whitespace-nowrap px-2.5 py-0.5',
    'text-xs font-medium ring-1 ring-inset transition-colors',
    $pill ? 'rounded-full' : 'rounded-md',
    $style['badge'],
]);

$e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
?>
<span
    <?php if ($removable): ?>x-data="{ visible: true }" x-show="visible" x-transition<?php endif; ?>
    class="<?= $e($classes) ?>"
>
    <?php if ($dot): ?>
        <span class="h-1.5 w-1.5 shrink-0 rounded-full <?= $e($style['dot']) ?>" aria-hidden="true"></span>
    <?php endif; ?>

    <?= $e($label) ?>

    <?php if ($removable): ?>
        <button
            type="button"
            @click="visible = false"
            class="-mr-1 inline-flex h-4 w-4 shrink-0 items-center justify-center rounded-full transition-colors focus:outline-none focus-visible:ring-2 <?= $e($style['close']) ?>"
            aria-label="Retirer"
        >
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-3 w-3" aria-hidden="true">
                <path d="M6.28 5.22a.75.75 0 00-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 101.06 1.06L10 11.06l3.72 3.72a.75.75 0 101.06-1.06L11.06 10l3.72-3.72a.75.75 0 00-1.06-1.06L10 8.94 6.28 5.22z" />
            </svg>
        </button>
    <?php endif; ?>
</span>