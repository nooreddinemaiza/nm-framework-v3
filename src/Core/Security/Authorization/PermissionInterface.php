<?php

declare(strict_types=1);

namespace Core\Security\Authorization;

interface PermissionInterface
{
    public static function all(): array;

    public function getName(): ?string;
}