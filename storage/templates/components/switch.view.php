<?php
$name = $name ?? '';
$id = $id ?? $name;
$checked = $checked ?? false;
$value = $value ?? 'on';
$label = $label ?? '';
$required = $required ?? false;
$disabled = $disabled ?? false;
$error = $error ?? null;
$size = $size ?? 'md';
$color = $color ?? 'primary';

$sizeClass = match($size) {
    'sm' => 'switch-sm',
    'lg' => 'switch-lg',
    default => '',
};

$colorClass = match($color) {
    'success' => 'switch-success',
    'danger' => 'switch-danger',
    'warning' => 'switch-warning',
    default => 'switch-primary',
};
?>
<div class="form-group switch-group <?= $error ? 'has-error' : '' ?>">
    <label class="switch-wrapper <?= $sizeClass ?> <?= $colorClass ?>">
        <input
            type="checkbox"
            name="<?= $name ?>"
            id="<?= $id ?>"
            value="<?= $value ?>"
            <?= $checked ? 'checked' : '' ?>
            <?= $required ? 'required' : '' ?>
            <?= $disabled ? 'disabled' : '' ?>
            class="switch-input <?= $error ? 'is-invalid' : '' ?>"
            <?php foreach ($attributes ?? [] as $key => $value): ?>
                <?= $key ?>="<?= $value ?>"
            <?php endforeach; ?>
        >
        <span class="switch-slider"></span>
    </label>
    
    <?php if ($label): ?>
        <span class="switch-label-text"><?= $label ?></span>
    <?php endif; ?>
    
    <?php if ($error): ?>
        <p class="form-error"><?= $error ?></p>
    <?php endif; ?>
</div>