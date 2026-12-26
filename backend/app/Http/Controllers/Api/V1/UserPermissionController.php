<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\SyncUserPermissionsRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\Audit\ActivityLogService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class UserPermissionController extends Controller
{
    public function __construct(private readonly ActivityLogService $audit) {}

    public function show(User $user)
    {
        $user->load(['permissions', 'roles.permissions']);
        $direct = $user->permissions->map(fn ($p) => [
            'permission_id' => $p->id,
            'name' => $p->name,
            'effect' => $p->pivot->effect,
        ])->values();
        $rolePermissions = $user->roles->flatMap->permissions->pluck('name')->unique()->values();

        return ApiResponse::success([
            'user_id' => $user->id,
            'direct_permissions' => $direct,
            'role_permission_names' => $rolePermissions,
        ], 'User permissions retrieved successfully.');
    }

    public function sync(SyncUserPermissionsRequest $request, User $user)
    {
        return DB::transaction(function () use ($request, $user) {
            $old = $user->permissions()->get()->map(fn ($p) => ['permission_id' => $p->id, 'effect' => $p->pivot->effect])->values()->all();
            $sync = [];
            foreach ($request->validated('permissions') as $item) {
                $sync[$item['permission_id']] = ['effect' => $item['effect']];
            }
            $user->permissions()->sync($sync);
            $this->audit->log($request->user()?->id, 'users.permissions_sync', 'users', $user, ['permissions' => $old], ['permissions' => array_values($request->validated('permissions'))], $request);
            return ApiResponse::success(new UserResource($user->load(['roles', 'branch'])), 'User permission overrides updated successfully.');
        });
    }
}
