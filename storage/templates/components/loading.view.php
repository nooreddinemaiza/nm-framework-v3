<?php
$size = $size ?? 'md';
$variant = $variant ?? 'primary';
$label = $label ?? 'Chargement...';
$showLabel = $showLabel ?? true;
$type = $type ?? 'spinner';
$overlay = $overlay ?? false;

$sizeClasses = [
    'xs' => 'loading-xs',
    'sm' => 'loading-sm',
    'md' => 'loading-md',
    'lg' => 'loading-lg',
    'xl' => 'loading-xl',
];

$sizeClass = $sizeClasses[$size] ?? 'loading-md';

$variantClasses = [
    'primary' => 'loading-primary',
    'secondary' => 'loading-secondary',
    'success' => 'loading-success',
    'danger' => 'loading-danger',
    'warning' => 'loading-warning',
    'white' => 'loading-white',
];

$variantClass = $variantClasses[$variant] ?? 'loading-primary';
?>

<?php if ($overlay): ?>
<div class="loading-overlay">
<?php endif; ?>

<div class="loading-wrapper <?= $sizeClass ?> <?= $variantClass ?>" role="status" <?php foreach ($attributes ?? [] as $key => $value): ?><?= $key ?>="<?= $value ?>"<?php endforeach; ?>>
    <?php if ($type === 'spinner'): ?>
        <svg class="loading-spinner" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
            <circle class="loading-track" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
            <path class="loading-head" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
        </svg>
    <?php elseif ($type === 'dots'): ?>
        <div class="loading-dots">
            <span></span><span></span><span></span>
        </div>
    <?php elseif ($type === 'pulse'): ?>
        <div class="loading-pulse"></div>
    <?php elseif ($type === 'bar'): ?>
        <div class="loading-bar">
            <div class="loading-bar-progress"></div>
        </div>
    <?php endif; ?>
    
    <?php if ($showLabel && $label): ?>
        <span class="loading-label"><?= $label ?></span>
    <?php endif; ?>
    <span class="sr-only"><?= $label ?></span>
</div>

<?php if ($overlay): ?>
</div>
<?php endif; ?>