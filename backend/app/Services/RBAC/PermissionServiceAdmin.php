<?php

namespace App\Services\RBAC;

use App\Models\Permission;
use App\Services\Audit\ActivityLogService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class PermissionServiceAdmin
{
    public function __construct(private readonly ActivityLogService $audit) {}

    public function list(array $filters): LengthAwarePaginator
    {
        $query = Permission::query();
        if (! empty($filters['search'])) {
            $s = $filters['search'];
            $query->where(function ($q) use ($s) {
                $q->where('name', 'like', "%{$s}%")
                    ->orWhere('module', 'like', "%{$s}%")
                    ->orWhere('action', 'like', "%{$s}%")
                    ->orWhere('display_name', 'like', "%{$s}%");
            });
        }
        if (! empty($filters['module'])) {
            $query->where('module', $filters['module']);
        }
        return $query->orderBy('module')->orderBy('action')->paginate(min((int) ($filters['per_page'] ?? 50), 200));
    }

    public function create(array $data, Request $request): Permission
    {
        $name = $data['module'].'.'.$data['action'];
        if (Permission::query()->where('name', $name)->exists()) {
            throw ValidationException::withMessages(['name' => 'Permission already exists.']);
        }

        $permission = Permission::query()->create([
            'module' => $data['module'],
            'action' => $data['action'],
            'name' => $name,
            'display_name' => $data['display_name'] ?? str($data['module'])->replace('_', ' ')->title().' '.str($data['action'])->replace('_', ' ')->title(),
            'description' => $data['description'] ?? null,
        ]);

        $this->audit->log($request->user()?->id, 'permissions.create', 'permissions', $permission, null, $permission->toArray(), $request);
        return $permission;
    }
}
