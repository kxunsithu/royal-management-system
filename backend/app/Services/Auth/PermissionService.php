<?php

namespace App\Services\Auth;

use App\Models\User;

class PermissionService
{
    public function userHasPermission(User $user, string $permissionName): bool
    {
        if ($user->status !== 'active') {
            return false;
        }

        $override = $user->permissions()->where('name', $permissionName)->first();
        if ($override) {
            return $override->pivot->effect === 'allow';
        }

        return $user->roles()
            ->whereHas('permissions', fn ($q) => $q->where('name', $permissionName))
            ->exists();
    }
}
