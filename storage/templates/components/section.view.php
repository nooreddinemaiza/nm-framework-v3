<?php
$title = $title ?? null;
$subtitle = $subtitle ?? null;
$variant = $variant ?? 'default';
$padding = $padding ?? 'md';

$variantClass = match($variant) {
    'muted' => 'section-muted',
    'primary' => 'section-primary',
    'accent' => 'section-accent',
    default => 'section-default',
};

$paddingClass = match($padding) {
    'none' => 'section-padding-none',
    'sm' => 'section-padding-sm',
    'lg' => 'section-padding-lg',
    'xl' => 'section-padding-xl',
    default => 'section-padding-md',
};
?>
<section class="section <?= $variantClass ?> <?= $paddingClass ?>">
    <?php if ($title): ?>
        <header class="section-header">
            <h2 class="section-title"><?= $title ?></h2>
            <?php if ($subtitle): ?>
                <p class="section-subtitle"><?= $subtitle ?></p>
            <?php endif; ?>
        </header>
    <?php endif; ?>
    
    <div class="section-content">
        {!! $slot ?? '' !!}
    </div>
</section>