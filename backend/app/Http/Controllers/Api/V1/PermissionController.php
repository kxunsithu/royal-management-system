<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Permission\StorePermissionRequest;
use App\Http\Resources\PermissionResource;
use App\Models\Permission;
use App\Services\RBAC\PermissionServiceAdmin;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class PermissionController extends Controller
{
    public function __construct(private readonly PermissionServiceAdmin $permissions) {}

    public function index(Request $request)
    {
        $paginator = $this->permissions->list($request->only(['search', 'module', 'per_page']));
        $paginator->setCollection($paginator->getCollection()->map(fn ($p) => (new PermissionResource($p))->toArray($request)));
        return ApiResponse::success($paginator, 'Permissions retrieved successfully.');
    }

    public function store(StorePermissionRequest $request)
    {
        $permission = $this->permissions->create($request->validated(), $request);
        return ApiResponse::success(new PermissionResource($permission), 'Permission created successfully.', 201);
    }

    public function show(Permission $permission)
    {
        return ApiResponse::success(new PermissionResource($permission), 'Permission retrieved successfully.');
    }
}
