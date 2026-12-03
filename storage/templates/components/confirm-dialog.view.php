<?php
$title = $title ?? 'Confirmer';
$message = $message ?? 'Êtes-vous sûr de vouloir effectuer cette action ?';
$confirmLabel = $confirmLabel ?? 'Confirmer';
$cancelLabel = $cancelLabel ?? 'Annuler';
$confirmVariant = $confirmVariant ?? 'danger';
$open = $open ?? false;

$variantClasses = [
    'primary' => 'btn-primary',
    'danger' => 'btn-danger',
    'success' => 'btn-success',
    'warning' => 'btn-warning',
];
$confirmClass = $variantClasses[$confirmVariant] ?? 'btn-danger';
?>

<div
    x-data="confirmDialog(<?= $open ? 'true' : 'false' ?>)"
    x-show="open"
    x-cloak
    @keydown.escape="close()"
    class="fixed inset-0 z-50 flex items-center justify-center"
    <?php foreach ($attributes ?? [] as $key => $value): ?>
        <?= $key ?>="<?= $value ?>"
    <?php endforeach; ?>
>
    <!-- Backdrop -->
    <div
        class="fixed inset-0 bg-black/50 backdrop-blur-sm"
        x-show="open"
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        @click="close()"
    ></div>
    
    <!-- Dialog -->
    <div
        class="relative z-10 w-full max-w-md p-6 bg-card rounded-xl shadow-2xl border border-border"
        x-show="open"
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0 scale-95"
        x-transition:enter-end="opacity-100 scale-100"
    >
        <div class="flex items-start gap-4">
            <div class="flex-shrink-0 w-12 h-12 rounded-full bg-red-100 dark:bg-red-900/30 flex items-center justify-center">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" class="w-6 h-6 text-red-500 dark:text-red-400">
                    <path fill-rule="evenodd" d="M9.401 3.003c1.155-2 4.043-2 5.197 0l7.355 12.748c1.154 2-.29 4.5-2.599 4.5H4.645c-2.309 0-3.752-2.5-2.598-4.5L9.4 3.003zM12 8.25a.75.75 0 01.75.75v3.75a.75.75 0 01-1.5 0V9a.75.75 0 01.75-.75zm0 8.25a.75.75 0 100-1.5.75.75 0 000 1.5z" clip-rule="evenodd" />
                </svg>
            </div>
            
            <div class="flex-1">
                <h3 class="text-lg font-semibold text-fg"><?= $title ?></h3>
                <?php if ($message): ?>
                    <p class="mt-2 text-sm text-muted"><?= $message ?></p>
                <?php endif; ?>
                <?php if ($slot ?? ''): ?>
                    <div class="mt-2">{!! $slot !!}</div>
                <?php endif; ?>
            </div>
        </div>
        
        <div class="mt-6 flex justify-end gap-3">
            <button
                type="button"
                @click="close()"
                class="btn-ghost"
            >
                <?= $cancelLabel ?>
            </button>
            <button
                type="button"
                @click="confirm()"
                class="<?= $confirmClass ?>"
            >
                <?= $confirmLabel ?>
            </button>
        </div>
    </div>
</div>

<script>
function confirmDialog(initialOpen = false) {
    return {
        open: initialOpen,
        resolve: null,
        reject: null,
        
        openDialog() {
            return new Promise((resolve, reject) => {
                this.open = true;
                this.resolve = resolve;
                this.reject = reject;
            });
        },
        
        confirm() {
            this.open = false;
            if (this.resolve) {
                this.resolve(true);
            }
        },
        
        close() {
            this.open = false;
            if (this.reject) {
                this.reject(new Error('Annulé'));
            }
        }
    }
}
</script>