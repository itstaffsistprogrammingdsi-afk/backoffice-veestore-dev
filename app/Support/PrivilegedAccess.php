<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Collection;

final class PrivilegedAccess
{
    public const SUPERADMIN_ROLES = ['Superadmin', 'super-admin'];

    public static function isSuperAdmin(?User $user): bool
    {
        return $user !== null
            && method_exists($user, 'hasRole')
            && $user->hasRole(self::SUPERADMIN_ROLES);
    }

    public static function isPrivilegedRoleName(?string $name): bool
    {
        return in_array(strtolower(trim((string) $name)), ['superadmin', 'super-admin'], true);
    }

    public static function permissionNames(?User $user): Collection
    {
        if ($user === null) {
            return collect();
        }

        return $user->getAllPermissions()
            ->pluck('name')
            ->map(fn ($name): string => (string) $name)
            ->unique()
            ->values();
    }

    public static function canManageUser(?User $actor, User $target): bool
    {
        if ($actor === null) {
            return false;
        }

        if (self::isSuperAdmin($actor)) {
            return true;
        }

        if ($actor->is($target) || $target->hasRole(self::SUPERADMIN_ROLES)) {
            return false;
        }

        return self::permissionNames($target)
            ->diff(self::permissionNames($actor))
            ->isEmpty();
    }
}
