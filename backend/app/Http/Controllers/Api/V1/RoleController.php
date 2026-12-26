<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Role\StoreRoleRequest;
use App\Http\Requests\Role\SyncRolePermissionsRequest;
use App\Http\Requests\Role\UpdateRoleRequest;
use App\Http\Resources\RoleResource;
use App\Models\Role;
use App\Services\RBAC\RoleService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class RoleController extends Controller
{
    public function __construct(private readonly RoleService $roles) {}

    public function index(Request $request)
    {
        $paginator = $this->roles->list($request->only(['search', 'per_page']));
        $paginator->setCollection($paginator->getCollection()->map(fn ($r) => (new RoleResource($r))->toArray($request)));
        return ApiResponse::success($paginator, 'Roles retrieved successfully.');
    }

    public function store(StoreRoleRequest $request)
    {
        $role = $this->roles->create($request->validated(), $request);
        return ApiResponse::success(new RoleResource($role), 'Role created successfully.', 201);
    }

    public function show(Role $role)
    {
        $role->load('permissions')->loadCount('users');
        return ApiResponse::success(new RoleResource($role), 'Role retrieved successfully.');
    }

    public function update(UpdateRoleRequest $request, Role $role)
    {
        $role = $this->roles->update($role, $request->validated(), $request);
        return ApiResponse::success(new RoleResource($role), 'Role updated successfully.');
    }

    public function destroy(Request $request, Role $role)
    {
        $this->roles->delete($role, $request);
        return ApiResponse::success(null, 'Role deleted successfully.');
    }

    public function syncPermissions(SyncRolePermissionsRequest $request, Role $role)
    {
        $role = $this->roles->syncPermissions($role, $request->validated('permission_ids'), $request);
        return ApiResponse::success(new RoleResource($role), 'Role permissions updated successfully.');
    }
}
