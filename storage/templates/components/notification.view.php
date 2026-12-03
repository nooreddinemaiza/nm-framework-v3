<?php
$variant = $variant ?? 'info';
$title = $title ?? '';
$message = $message ?? '';
$dismissible = $dismissible ?? true;
$autoDismiss = $autoDismiss ?? null;
$position = $position ?? 'top-right';
$icon = $icon ?? null;
$actions = $actions ?? [];

$variantClasses = [
    'info' => 'notification-info',
    'success' => 'notification-success',
    'warning' => 'notification-warning',
    'danger' => 'notification-danger',
];

$variantClass = $variantClasses[$variant] ?? 'notification-info';

$icons = [
    'info' => '<path stroke-linecap="round" stroke-linejoin="round" d="M11.25 11.25l.041-.02a.75.75 0 011.063.852l-.708 2.836a.75.75 0 001.063.853l.041-.021M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-9-3.75h.008v.008H12V8.25z" />',
    'success' => '<path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />',
    'warning' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />',
    'danger' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z" />',
];

$iconPath = $icon ?? $icons[$variant] ?? $icons['info'];

// Position CSS
$positionClasses = [
    'top-left' => 'top-0 left-0',
    'top-right' => 'top-0 right-0',
    'bottom-left' => 'bottom-0 left-0',
    'bottom-right' => 'bottom-0 right-0',
    'top-center' => 'top-0 left-1/2 -translate-x-1/2',
    'bottom-center' => 'bottom-0 left-1/2 -translate-x-1/2',
];

$positionClass = $positionClasses[$position] ?? 'top-0 right-0';
?>
<div
    x-data="notification(<?= $autoDismiss ?: 'null' ?>)"
    x-init="init()"
    x-show="visible"
    x-transition:enter="transition ease-out duration-300"
    x-transition:enter-start="opacity-0 transform translate-y-2"
    x-transition:enter-end="opacity-100 transform translate-y-0"
    x-transition:leave="transition ease-in duration-200"
    x-transition:leave-start="opacity-100"
    x-transition:leave-end="opacity-0 transform translate-y-2"
    class="notification <?= $variantClass ?> <?= $positionClass ?>"
    role="alert"
    <?php foreach ($attributes ?? [] as $key => $value): ?>
        <?= $key ?>="<?= $value ?>"
    <?php endforeach; ?>
>
    <div class="notification-body">
        <?php if ($iconPath): ?>
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="notification-icon">
                <?= $iconPath ?>
            </svg>
        <?php endif; ?>
        
        <div class="notification-content">
            <?php if ($title): ?>
                <h4 class="notification-title"><?= $title ?></h4>
            <?php endif; ?>
            <?php if ($message): ?>
                <p class="notification-message"><?= $message ?></p>
            <?php endif; ?>
            <?php if ($slot ?? ''): ?>
                <div class="notification-slot">{!! $slot !!}</div>
            <?php endif; ?>
            <?php if (!empty($actions)): ?>
                <div class="notification-actions">
                    <?php foreach ($actions as $action): ?>
                        <a href="<?= $action['url'] ?? '#' ?>" class="notification-action <?= $action['variant'] ?? 'primary' ?>">
                            <?= $action['label'] ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
    
    <?php if ($dismissible): ?>
        <button
            type="button"
            @click="dismiss()"
            class="notification-close"
            aria-label="Fermer"
        >
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4">
                <path d="M6.28 5.22a.75.75 0 00-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 101.06 1.06L10 11.06l3.72 3.72a.75.75 0 101.06-1.06L11.06 10l3.72-3.72a.75.75 0 00-1.06-1.06L10 8.94 6.28 5.22z" />
            </svg>
        </button>
    <?php endif; ?>
</div>

<script>
function notification(autoDismiss) {
    return {
        visible: true,
        init() {
            if (autoDismiss) {
                setTimeout(() => {
                    this.dismiss();
                }, autoDismiss);
            }
        },
        dismiss() {
            this.visible = false;
        }
    }
}
</script>