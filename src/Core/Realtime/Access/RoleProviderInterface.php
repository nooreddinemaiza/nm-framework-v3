<?php

declare(strict_types=1);

namespace Core\Realtime\Access;

interface RoleProviderInterface
{
    public function hasRole(string|int $userId, string $role): bool;
}
