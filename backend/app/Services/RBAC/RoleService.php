<?php

namespace App\Services\RBAC;

use App\Models\Role;
use App\Services\Audit\ActivityLogService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RoleService
{
    public function __construct(private readonly ActivityLogService $audit) {}

    public function list(array $filters): LengthAwarePaginator
    {
        $query = Role::query()->with('permissions')->withCount('users');
        if (! empty($filters['search'])) {
            $s = $filters['search'];
            $query->where(function ($q) use ($s) {
                $q->where('name', 'like', "%{$s}%")->orWhere('display_name', 'like', "%{$s}%");
            });
        }
        return $query->orderBy('name')->paginate(min((int) ($filters['per_page'] ?? 15), 100));
    }

    public function create(array $data, Request $request): Role
    {
        return DB::transaction(function () use ($data, $request) {
            $role = Role::query()->create([
                'name' => $data['name'],
                'display_name' => $data['display_name'],
                'description' => $data['description'] ?? null,
                'is_system_default' => false,
            ]);
            if (! empty($data['permission_ids'])) {
                $role->permissions()->sync($data['permission_ids']);
            }
            $this->audit->log($request->user()?->id, 'roles.create', 'roles', $role, null, $role->toArray(), $request);
            return $role->load('permissions');
        });
    }

    public function update(Role $role, array $data, Request $request): Role
    {
        return DB::transaction(function () use ($role, $data, $request) {
            $old = $role->only(['name', 'display_name', 'description', 'is_system_default']);
            $payload = collect($data)->only(['name', 'display_name', 'description'])->toArray();
            // Protect system role identity from accidental rename? allow display/description/permissions; keep name stable if system default.
            if ($role->is_system_default && isset($payload['name']) && $payload['name'] !== $role->name) {
                throw ValidationException::withMessages(['name' => 'System default role name cannot be changed.']);
            }
            $role->fill($payload)->save();
            if (array_key_exists('permission_ids', $data)) {
                $role->permissions()->sync($data['permission_ids'] ?? []);
            }
            $this->audit->log($request->user()?->id, 'roles.update', 'roles', $role, $old, $role->only(['name','display_name','description','is_system_default']), $request);
            return $role->load('permissions');
        });
    }

    public function delete(Role $role, Request $request): void
    {
        if ($role->is_system_default) {
            throw ValidationException::withMessages(['role' => 'System default roles cannot be deleted.']);
        }
        if ($role->users()->exists()) {
            throw ValidationException::withMessages(['role' => 'Role is assigned to users and cannot be deleted.']);
        }
        $old = $role->only(['name', 'display_name']);
        $role->permissions()->detach();
        $role->delete();
        $this->audit->log($request->user()?->id, 'roles.delete', 'roles', null, $old, null, $request);
    }

    public function syncPermissions(Role $role, array $permissionIds, Request $request): Role
    {
        $old = $role->permissions()->pluck('permissions.id')->values()->all();
        $role->permissions()->sync($permissionIds);
        $this->audit->log($request->user()?->id, 'roles.permissions_sync', 'roles', $role, ['permission_ids' => $old], ['permission_ids' => array_values($permissionIds)], $request);
        return $role->load('permissions');
    }
}
