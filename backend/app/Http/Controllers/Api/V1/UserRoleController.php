<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\SyncUserRolesRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\Audit\ActivityLogService;
use App\Support\ApiResponse;
use Illuminate\Support\Facades\DB;

class UserRoleController extends Controller
{
    public function __construct(private readonly ActivityLogService $audit) {}

    public function sync(SyncUserRolesRequest $request, User $user)
    {
        return DB::transaction(function () use ($request, $user) {
            $old = $user->roles()->pluck('roles.id')->values()->all();
            $roleIds = $request->validated('role_ids');
            $user->roles()->sync($roleIds);
            $this->audit->log($request->user()?->id, 'users.roles_sync', 'users', $user, ['role_ids' => $old], ['role_ids' => array_values($roleIds)], $request);
            return ApiResponse::success(new UserResource($user->load(['roles', 'branch'])), 'User roles updated successfully.');
        });
    }
}
