<?php

use App\Models\Delivery;
use App\Models\User;
use App\Services\Auth\PermissionService;
use Illuminate\Support\Facades\Broadcast;

/*
|--------------------------------------------------------------------------
| Broadcast Channels
|--------------------------------------------------------------------------
|
| All channels are private and authorized through dynamic module.action
| permissions or record ownership (never hardcoded role names).
|
*/

Broadcast::channel('user.{userId}', function (User $user, string $userId): bool {
    $permissions = app(PermissionService::class);
    return (string) $user->id === $userId
        || $permissions->userHasPermission($user, 'broadcasting.view_all')
        || $permissions->userHasPermission($user, 'notifications.view_all');
});

Broadcast::channel('branch.{branchId}', function (User $user, string $branchId): bool {
    $permissions = app(PermissionService::class);
    if ($permissions->userHasPermission($user, 'broadcasting.view_all')
        || $permissions->userHasPermission($user, 'notifications.view_all')) {
        return true;
    }
    return $user->branch_id !== null && (string) $user->branch_id === $branchId;
});

Broadcast::channel('delivery.{deliveryId}', function (User $user, string $deliveryId): bool {
    $delivery = Delivery::query()->find($deliveryId);
    if (! $delivery) {
        return false;
    }
    $permissions = app(PermissionService::class);
    if ($permissions->userHasPermission($user, 'deliveries.view_all')) {
        return true;
    }
    if ($permissions->userHasPermission($user, 'deliveries.view_branch')) {
        return $user->branch_id !== null && (string) $delivery->branch_id === (string) $user->branch_id;
    }
    return $delivery->assigned_to !== null && (string) $delivery->assigned_to === (string) $user->id;
});
