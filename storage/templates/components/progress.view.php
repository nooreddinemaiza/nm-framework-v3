<?php
$value = $value ?? 0;
$max = $max ?? 100;
$variant = $variant ?? 'primary';
$size = $size ?? 'md';
$showLabel = $showLabel ?? true;
$labelFormat = $labelFormat ?? '%s%%';
$animated = $animated ?? false;

// Échappement centralisé pour tout ce qui va dans le HTML
$e = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

// N'accepte que des noms d'attributs valides, comme le reste du système de composants
$isValidAttrName = static fn(string $key): bool => (bool) preg_match('/^[a-zA-Z_:][a-zA-Z0-9_:.-]*$/', $key);

// --- Couleurs par variant -------------------------------------------------
$trackClasses = [
    'primary' => 'bg-indigo-100 dark:bg-indigo-500/10',
    'success' => 'bg-emerald-100 dark:bg-emerald-500/10',
    'danger'  => 'bg-red-100 dark:bg-red-500/10',
    'warning' => 'bg-amber-100 dark:bg-amber-500/10',
    'info'    => 'bg-sky-100 dark:bg-sky-500/10',
];
$trackClass = $trackClasses[$variant] ?? $trackClasses['primary'];

$barClasses = [
    'primary' => 'bg-indigo-600 dark:bg-indigo-500',
    'success' => 'bg-emerald-600 dark:bg-emerald-500',
    'danger'  => 'bg-red-600 dark:bg-red-500',
    'warning' => 'bg-amber-500 dark:bg-amber-500',
    'info'    => 'bg-sky-600 dark:bg-sky-500',
];
$barClass = $barClasses[$variant] ?? $barClasses['primary'];

// --- Tailles ---------------------------------------------------------
$sizeClasses = [
    'sm' => 'h-1.5',
    'md' => 'h-2.5',
    'lg' => 'h-4',
];
$sizeClass = $sizeClasses[$size] ?? $sizeClasses['md'];

$percentage = $max > 0 ? min(100, ($value / $max) * 100) : 0;

$stripesClass = $animated
    ? 'bg-[length:1rem_1rem] bg-[image:repeating-linear-gradient(45deg,rgba(255,255,255,.25)_0,rgba(255,255,255,.25)_1px,transparent_1px,transparent_.5rem)] animate-[progress-stripes_1s_linear_infinite]'
    : '';
?>
<?php if ($animated): ?>
<style>
    @keyframes progress-stripes {
        from { background-position: 1rem 0; }
        to { background-position: 0 0; }
    }
</style>
<?php endif; ?>

<div
    class="w-full"
    <?php foreach ($attributes ?? [] as $key => $val): ?>
        <?php if ($isValidAttrName((string) $key)): ?>
            <?= $e($key) ?>="<?= $e($val) ?>"
        <?php endif; ?>
    <?php endforeach; ?>
>
    <?php if ($showLabel): ?>
        <div class="mb-1 flex items-center justify-between">
            <span class="text-xs font-medium text-slate-600 dark:text-slate-300">
                <?= $e(sprintf($labelFormat, round($percentage))) ?>
            </span>
        </div>
    <?php endif; ?>

    <div class="w-full overflow-hidden rounded-full <?= $e($trackClass) ?> <?= $e($sizeClass) ?>">
        <div
            class="flex h-full items-center justify-end overflow-hidden rounded-full <?= $e($barClass) ?> <?= $e($stripesClass) ?> transition-[width] duration-500 ease-out"
            style="width: <?= $e($percentage) ?>%"
            role="progressbar"
            aria-valuenow="<?= $e($value) ?>"
            aria-valuemin="0"
            aria-valuemax="<?= $e($max) ?>"
            x-data="{ width: 0 }"
            x-init="setTimeout(() => width = <?= $e($percentage) ?>, 50)"
            x-bind:style="'width: ' + width + '%'"
            x-transition:enter="transition-all duration-500 ease-out"
        >
            <?php if ($showLabel && $percentage > 15): ?>
                <span class="mr-1.5 whitespace-nowrap text-[10px] font-semibold leading-none text-white">
                    <?= $e(sprintf($labelFormat, round($percentage))) ?>
                </span>
            <?php endif; ?>
        </div>
    </div>
</div>