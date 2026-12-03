<?php
$name = $name ?? '';
$id = $id ?? $name;
$value = $value ?? '';
$placeholder = $placeholder ?? '';
$rows = $rows ?? 4;
$cols = $cols ?? 50;
$required = $required ?? false;
$disabled = $disabled ?? false;
$readonly = $readonly ?? false;
$error = $error ?? null;
$label = $label ?? null;
$hint = $hint ?? null;
?>
<div class="form-group">
    <?php if ($label): ?>
        <label for="<?= $id ?>" class="form-label<?= $required ? ' form-label-required' : '' ?>"><?= $label ?></label>
    <?php endif; ?>
    
    <textarea
        name="<?= $name ?>"
        id="<?= $id ?>"
        placeholder="<?= $placeholder ?>"
        rows="<?= $rows ?>"
        cols="<?= $cols ?>"
        <?= $required ? 'required' : '' ?>
        <?= $disabled ? 'disabled' : '' ?>
        <?= $readonly ? 'readonly' : '' ?>
        class="form-textarea <?= $error ? 'is-invalid' : '' ?>"
        <?php foreach ($attributes ?? [] as $key => $value): ?>
            <?= $key ?>="<?= $value ?>"
        <?php endforeach; ?>
    ><?= htmlspecialchars($value) ?></textarea>
    
    <?php if ($hint): ?>
        <p class="form-hint"><?= $hint ?></p>
    <?php endif; ?>
    
    <?php if ($error): ?>
        <p class="form-error"><?= $error ?></p>
    <?php endif; ?>
</div>