<?php

declare(strict_types=1);

namespace Core\Security\Authorization;

interface RoleInterface
{

    public static function findBySlug(string $slug): ?static;
    public static function getIdBySlug(string $slug): ?static;
    public static function forUser(int|string $value): array;
    public function usedBy(): array;
    public function assignTo(int|string $userId): bool;
    public function removeFrom(int|string $userId): bool;
    public function replaceAll(int|string $userId): bool;
    public function isAssignedTo(int|string $userId): bool;
    public function getLevel(): int;
    public function outranks(RoleInterface $other): bool;
    public function getSlug(): string;
    public function permissions(): array;
    public function hasPermission(string $permissionName): bool;
    public function grantPermission(PermissionInterface $permission): bool;
    public function revokePermission(PermissionInterface $permission): bool;
}