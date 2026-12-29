<?php

namespace App\Services\Branch;

use App\Models\User;
use App\Services\Auth\PermissionService;

class BranchScopeService
{
    public function __construct(private readonly PermissionService $permissions) {}

    public function canAccessAllBranches(User $user): bool
    {
        return $this->permissions->userHasPermission($user, 'branches.view_all');
    }

    public function canAccessAllUsers(User $user): bool
    {
        return $this->permissions->userHasPermission($user, 'users.view_all');
    }

    public function canAccessAllForModule(User $user, string $module): bool
    {
        return $this->permissions->userHasPermission($user, $module . '.view_all');
    }

    public function accessibleBranchId(User $user): ?string
    {
        return $this->canAccessAllBranches($user) ? null : $user->branch_id;
    }

    public function accessibleUserBranchId(User $user): ?string
    {
        return $this->canAccessAllUsers($user) ? null : $user->branch_id;
    }

    /**
     * Returns null when the user may access all branches for the module,
     * otherwise the single branch the user is restricted to.
     */
    public function accessibleModuleBranchId(User $user, string $module): ?string
    {
        return $this->canAccessAllForModule($user, $module) ? null : $user->branch_id;
    }
}
