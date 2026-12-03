<?php

declare(strict_types=1);

namespace Core\View\Component;

final class NavBadge
{
    public function __construct(
        public readonly string $text,
        public readonly string $variant = 'default',
    ) {}
}