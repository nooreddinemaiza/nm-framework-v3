<?php
//tabsContainer.view.php
$tabs = $tabs ?? [];
$active = $active ?? 0;
$variant = $variant ?? 'default';

// Si pas de tabs, ne rien afficher
if (empty($tabs)) {
    return;
}

$variantClass = match($variant) {
    'pills' => 'tabs-pills',
    'underline' => 'tabs-underline',
    default => '',
};
?>
<div x-data="{ activeTab: <?= $active ?> }" class="tabs <?= $variantClass ?>">
    <ul class="tabs-list" role="tablist">
        <?php foreach ($tabs as $index => $tab): ?>
            <li class="tabs-item" role="none">
                <button
                    class="tabs-trigger"
                    role="tab"
                    x-bind:aria-selected="activeTab === <?= $index ?>"
                    @click="activeTab = <?= $index ?>"
                    x-bind:class="{ 'tabs-active': activeTab === <?= $index ?> }"
                >
                    <?php if (!empty($tab['icon'])): ?>
                        <span class="tabs-icon"><?= $tab['icon'] ?></span>
                    <?php endif; ?>
                    <?= $tab['label'] ?>
                    <?php if (!empty($tab['badge'])): ?>
                        <span class="tabs-badge"><?= $tab['badge'] ?></span>
                    <?php endif; ?>
                </button>
            </li>
        <?php endforeach; ?>
    </ul>
    
    <div class="tabs-panels">
        <?php foreach ($tabs as $index => $tab): ?>
            <div
                class="tabs-panel"
                role="tabpanel"
                x-show="activeTab === <?= $index ?>"
                x-transition:enter="transition ease-out duration-200"
                x-transition:enter-start="opacity-0"
                x-transition:enter-end="opacity-100"
            >
                {!! $tab['content'] ?? '' !!}
            </div>
        <?php endforeach; ?>
    </div>
</div>