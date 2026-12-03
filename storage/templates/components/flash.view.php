<?php
$messages = $messages ?? [];
$variantClasses = [
    'info' => 'alert-info',
    'success' => 'alert-success',
    'warning' => 'alert-warning',
    'error' => 'alert-error',
];

$icons = [
    'info' => '<path stroke-linecap="round" stroke-linejoin="round" d="M11.25 11.25l.041-.02a.75.75 0 011.063.852l-.708 2.836a.75.75 0 001.063.853l.041-.021M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-9-3.75h.008v.008H12V8.25z" />',
    'success' => '<path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />',
    'warning' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />',
    'error' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z" />',
];

$dismissible = $dismissible ?? true;
$autoDismiss = $autoDismiss ?? 5000;

if (empty($messages)) {
    return;
}

?>
<div x-data="flashMessages(<?= $autoDismiss ?: 'null' ?>)" x-init="init()">
    <template x-for="(message, index) in messages" :key="index">
        <div x-show="visible[index]" x-transition:enter="transition ease-out duration-300"
            x-transition:enter-start="opacity-0 transform -translate-y-4"
            x-transition:enter-end="opacity-100 transform translate-y-0"
            x-transition:leave="transition ease-in duration-200" x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0 transform -translate-y-4" class="alert mt-3" :class="message.type"
            role="alert">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5"
                stroke="currentColor" class="h-5 w-5 flex-shrink-0" x-html="message.type">
            </svg>

            <div class="flex-1">
                <p class="text-sm" x-text="message.message"></p>
            </div>

            <?php if ($dismissible): ?>
                <button type="button" @click="dismiss(index)"
                    class="flex-shrink-0 rounded-md p-1 opacity-60 transition-opacity hover:opacity-100 focus:outline-none focus-ring"
                    aria-label="Fermer">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4">
                        <path
                            d="M6.28 5.22a.75.75 0 00-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 101.06 1.06L10 11.06l3.72 3.72a.75.75 0 101.06-1.06L11.06 10l3.72-3.72a.75.75 0 00-1.06-1.06L10 8.94 6.28 5.22z" />
                    </svg>
                </button>
            <?php endif; ?>
        </div>
    </template>
</div>

<script>
    function flashMessages(autoDismiss) {
        return {
            messages: <?= json_encode($messages) ?>,
            visible: <?= json_encode(array_fill(0, count($messages), true)) ?>,
            variantClasses: <?= json_encode($variantClasses) ?>,
            icons: <?= json_encode($icons) ?>,
            init() {
                if (autoDismiss) {
                    this.messages.forEach((_, index) => {
                        setTimeout(() => {
                            this.dismiss(index);
                        }, autoDismiss + index * 100);
                    });
                }
            },
            dismiss(index) {
                this.visible[index] = false;
                setTimeout(() => {
                    this.messages.splice(index, 1);
                    this.visible.splice(index, 1);
                }, 300);
            }
        }
    }
</script>