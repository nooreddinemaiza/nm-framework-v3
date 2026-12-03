<?php

if ($components instanceof \Core\View\Component\Slot) {
    $components = [$components];
} elseif (is_string($components)) {
    $components = [
        [
            'content' => $components,
        ],
    ];
} else
    $components = $components ?? [];
$items = $components ?? $items ?? [];
$ordered = $ordered ?? false;
$type = $type ?? 'none';
$variant = $variant ?? 'default';
$emptyMessage = $emptyMessage ?? 'Aucun élément';
$typeClass = match ($type) {
    'disc' => 'list-disc',
    'circle' => 'list-circle',
    'square' => 'list-square',
    'decimal' => 'list-decimal',
    'roman' => 'list-roman',
    default => 'list-none',
};

$variantClass = match ($variant) {
    'bordered' => 'list-bordered',
    'divided' => 'list-divided',
    'hover' => 'list-hover',
    default => '',
};
?>
<?php if ($ordered): ?>
    <ol class="list <?= $typeClass ?> <?= $variantClass ?>">
        <?php if (empty($items)): ?>
            <li class="list-empty"><?= $emptyMessage ?></li>
        <?php else: ?>
            <?php foreach ($items as $item): ?>
                <li class="list-item">
                    <?php if (is_array($item)): ?>
                        <?php if (!empty($item['icon'])): ?>
                            <span class="list-icon">{!! $item['icon'] !!}</span>
                        <?php endif; ?>
                        <span class="list-content"><?= $item['content'] ?? '' ?></span>
                        <?php if (!empty($item['badge'])): ?>
                            <span class="list-badge"><?= $item['badge'] ?></span>
                        <?php endif; ?>
                        <?php if (!empty($item['actions'])): ?>
                            <div class="list-actions">
                                <?php foreach ($item['actions'] as $action): ?>
                                    <a href="<?= $action['url'] ?>" class="list-action"><?= $action['label'] ?></a>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    <?php else: ?>
                        <?= $item ?>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        <?php endif; ?>
    </ol>
<?php else: ?>
    <ul class="list <?= $typeClass ?> <?= $variantClass ?>">
        <?php if (empty($items)): ?>
            <li class="list-empty"><?= $emptyMessage ?></li>
        <?php else: ?>
            <?php foreach ($items as $item): ?>
                <li class="list-item">
                    <?php if (is_array($item)): ?>
                        <?php if (!empty($item['icon'])): ?>
                            <span class="list-icon">{!! $item['icon'] !!}</span>
                        <?php endif; ?>
                        <span class="list-content"><?= $item['content'] ?? '' ?></span>
                        <?php if (!empty($item['badge'])): ?>
                            <span class="list-badge"><?= $item['badge'] ?></span>
                        <?php endif; ?>
                        <?php if (!empty($item['actions'])): ?>
                            <div class="list-actions">
                                <?php foreach ($item['actions'] as $action): ?>
                                    <a href="<?= $action['url'] ?>" class="list-action"><?= $action['label'] ?></a>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    <?php else: ?>
                        <?= $item ?>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        <?php endif; ?>
    </ul>
<?php endif; ?>