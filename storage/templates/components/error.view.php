<?php
$type = $type ?? 'input';
$errors = $errors ?? [];
if ($errors) {
    if (!is_array($errors))
        $errors = [$errors];
}
$name = $name ?? null;
$message = $message ?? null;
$showIcon = $showIcon ?? true;
$variant = $variant ?? 'danger';

// Si aucun message et aucun erreur, ne rien afficher
if (empty($errors) && empty($message)) {
    return;
}

$variantClasses = [
    'danger' => 'error-danger',
    'warning' => 'error-warning',
    'info' => 'error-info',
];

$variantClass = $variantClasses[$variant] ?? 'error-danger';

$icons = [
    'danger' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />',
    'warning' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />',
    'info' => '<path stroke-linecap="round" stroke-linejoin="round" d="M11.25 11.25l.041-.02a.75.75 0 011.063.852l-.708 2.836a.75.75 0 001.063.853l.041-.021M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-9-3.75h.008v.008H12V8.25z" />',
];

$icon = $icons[$variant] ?? $icons['danger'];
?>

<?php if ($type === 'input' && $name !== null): ?>
    <!-- Erreur pour un champ de formulaire -->
    <?php if (!empty($errors)): ?>
        <div class="form-error" <?php foreach ($attributes ?? [] as $key => $value): ?><?= $key ?>="<?= $value ?>" <?php endforeach; ?>>
            <?php if ($showIcon): ?>
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" class="w-4 h-4 flex-shrink-0">
                    <?= $icon ?>
                </svg>
            <?php endif; ?>
            <span><?= implode(' ', $errors) ?></span>
        </div>
    <?php endif; ?>
<?php elseif ($type === 'form'): ?>
    <!-- Résumé des erreurs de formulaire -->
    <?php if (!empty($errors)): ?>
        <div class="error-summary <?= $variantClass ?>" <?php foreach ($attributes ?? [] as $key => $value): ?><?= $key ?>="<?= $value ?>" <?php endforeach; ?>>
            <?php if ($showIcon): ?>
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"
                    class="error-summary-icon">
                    <?= $icon ?>
                </svg>
            <?php endif; ?>
            <div class="error-summary-content">
                <strong class="error-summary-title">{{ $title ?? 'Le formulaire contient des erreurs' }}</strong>
                <ul class="error-summary-list">
                    <?php foreach ($errors as $field => $fieldErrors): ?>
                        <?php if (is_array($fieldErrors)): ?>
                            <?php foreach ($fieldErrors as $error): ?>
                                <li><?= htmlspecialchars($error) ?></li>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <li><?= htmlspecialchars($fieldErrors) ?></li>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
    <?php endif; ?>
<?php else: ?>
    <!-- Erreur générale -->
    <?php if (!empty($errors) || !empty($message)): ?>
        <?php $errorMessages = !empty($errors) ? $errors : [$message]; ?>
        <div class="error-general <?= $variantClass ?>" <?php foreach ($attributes ?? [] as $key => $value): ?><?= $key ?>="<?= $value ?>" <?php endforeach; ?>>
            <?php if ($showIcon): ?>
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"
                    class="error-general-icon">
                    <?= $icon ?>
                </svg>
            <?php endif; ?>
            <div class="error-general-content">
                <?php if (count($errorMessages) === 1): ?>
                    <p class="error-general-message"><?= htmlspecialchars($errorMessages[0]) ?></p>
                <?php else: ?>
                    <ul class="error-general-list">
                        <?php foreach ($errorMessages as $err): ?>
                            <li><?= htmlspecialchars($err) ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
<?php endif; ?>