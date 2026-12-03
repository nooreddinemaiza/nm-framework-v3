<?php
$size = $size ?? 'md';
$variant = $variant ?? 'primary';
$label = $label ?? 'Chargement...';
$showLabel = $showLabel ?? true;

$sizeClass = match($size) {
    'sm' => 'spinner-sm',
    'lg' => 'spinner-lg',
    'xl' => 'spinner-xl',
    default => '',
};

$variantClass = match($variant) {
    'secondary' => 'spinner-secondary',
    'success' => 'spinner-success',
    'danger' => 'spinner-danger',
    'warning' => 'spinner-warning',
    default => 'spinner-primary',
};
?>
<div class="spinner-wrapper <?= $sizeClass ?> <?= $variantClass ?>" role="status">
    <svg class="spinner-svg" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
        <circle class="spinner-track" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
        <path class="spinner-head" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
    </svg>
    <?php if ($showLabel && $label): ?>
        <span class="spinner-label"><?= $label ?></span>
    <?php endif; ?>
    <span class="sr-only"><?= $label ?></span>
</div>