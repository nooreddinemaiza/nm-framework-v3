<?php
$items = $items ?? [];
$multiple = $multiple ?? false;
$active = is_array($active) ? $active : [$active];
?>
<div x-data="accordion(<?= json_encode($active) ?>, <?= $multiple ? 'true' : 'false' ?>)" class="accordion">
    <?php foreach ($items as $index => $item): ?>
        <div class="accordion-item">
            <h3 class="accordion-header">
                <button
                    class="accordion-trigger"
                    @click="toggle(<?= $index ?>)"
                    x-bind:aria-expanded="isOpen(<?= $index ?>)"
                    type="button"
                >
                    <span class="accordion-title"><?= $item['title'] ?></span>
                    <svg class="accordion-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" x-bind:class="{ 'rotate-180': isOpen(<?= $index ?>) }">
                        <path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" />
                    </svg>
                </button>
            </h3>
            <div
                class="accordion-content"
                x-show="isOpen(<?= $index ?>)"
                x-transition:enter="transition ease-out duration-200"
                x-transition:enter-start="opacity-0"
                x-transition:enter-end="opacity-100"
            >
                <div class="accordion-body">
                    {!! $item['content'] ?? '' !!}
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<script>
function accordion(initialActive, multiple) {
    return {
        active: initialActive,
        toggle(index) {
            if (multiple) {
                const idx = this.active.indexOf(index);
                if (idx > -1) {
                    this.active.splice(idx, 1);
                } else {
                    this.active.push(index);
                }
            } else {
                this.active = this.active[0] === index ? [] : [index];
            }
        },
        isOpen(index) {
            return this.active.includes(index);
        }
    }
}
</script>