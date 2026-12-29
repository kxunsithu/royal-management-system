<?php

namespace App\Services\Auth;

use App\Models\Permission;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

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

    /**
     * Active users holding a dynamic permission via an allow override or a role,
     * excluding explicit deny overrides.
     *
     * @return Collection<int, User>
     */
    public function usersWithPermission(string $permissionName): Collection
    {
        $permissionId = Permission::query()->where('name', $permissionName)->value('id');
        if (! $permissionId) {
            return collect();
        }

        $denied = DB::table('user_permissions')
            ->where('permission_id', $permissionId)
            ->where('effect', 'deny')
            ->pluck('user_id')
            ->all();

        return User::query()->where('status', 'active')
            ->when($denied, fn ($q) => $q->whereNotIn('id', $denied))
            ->where(function ($q) use ($permissionId) {
                $q->whereHas('permissions', fn ($p) => $p->where('permissions.id', $permissionId)
                    ->where('user_permissions.effect', 'allow'))
                    ->orWhereHas('roles.permissions', fn ($p) => $p->where('permissions.id', $permissionId));
            })
            ->get();
    }
}
