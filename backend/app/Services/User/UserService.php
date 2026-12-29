<?php

namespace App\Services\User;

use App\Models\User;
use App\Services\Audit\ActivityLogService;
use App\Services\Branch\BranchScopeService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class UserService
{
    public function __construct(
        private readonly ActivityLogService $audit,
        private readonly BranchScopeService $branchScope,
    ) {}

    public function list(array $filters, ?User $actor = null): LengthAwarePaginator
    {
        $query = User::query()->with(['roles', 'branch']);

        if ($actor) {
            $scopedBranchId = $this->branchScope->accessibleUserBranchId($actor);
            if ($scopedBranchId) {
                $query->where('branch_id', $scopedBranchId);
            }
        }

        if (! empty($filters['search'])) {
            $s = $filters['search'];
            $query->where(function ($q) use ($s) {
                $q->where('name', 'like', "%{$s}%")
                    ->orWhere('email', 'like', "%{$s}%")
                    ->orWhere('username', 'like', "%{$s}%")
                    ->orWhere('phone', 'like', "%{$s}%");
            });
        }
        if (! empty($filters['status'])) $query->where('status', $filters['status']);
        if (! empty($filters['branch_id'])) $query->where('branch_id', $filters['branch_id']);

        return $query->latest()->paginate(min((int) ($filters['per_page'] ?? 15), 100));
    }

    public function findForActor(User $user, ?User $actor = null): User
    {
        if ($actor) {
            $scopedBranchId = $this->branchScope->accessibleUserBranchId($actor);
            if ($scopedBranchId && $user->branch_id !== $scopedBranchId) {
                abort(403, 'Forbidden.');
            }
        }
        return $user;
    }

    public function create(array $data, Request $request): User
    {
        return DB::transaction(function () use ($data, $request) {
            $user = User::query()->create([
                'name' => $data['name'],
                'email' => $data['email'],
                'username' => $data['username'] ?? null,
                'phone' => $data['phone'] ?? null,
                'password' => $data['password'],
                'branch_id' => $data['branch_id'] ?? null,
                'status' => $data['status'] ?? 'active',
            ]);
            if (! empty($data['role_ids'])) {
                $user->roles()->sync($data['role_ids']);
            }
            $this->audit->log($request->user()?->id, 'users.create', 'users', $user, null, $this->safe($user), $request);
            return $user->load(['roles', 'branch']);
        });
    }

    public function update(User $user, array $data, Request $request): User
    {
        return DB::transaction(function () use ($user, $data, $request) {
            $this->findForActor($user, $request->user());
            $old = $this->safe($user);
            $payload = collect($data)->only(['name','email','username','phone','branch_id','status'])->toArray();
            if (! empty($data['password'])) $payload['password'] = $data['password'];
            $user->fill($payload)->save();
            if (array_key_exists('role_ids', $data)) {
                $user->roles()->sync($data['role_ids'] ?? []);
            }
            $this->audit->log($request->user()?->id, 'users.update', 'users', $user, $old, $this->safe($user->fresh()), $request);
            return $user->load(['roles', 'branch']);
        });
    }

    public function setStatus(User $user, string $status, Request $request): User
    {
        $this->findForActor($user, $request->user());
        $old = $this->safe($user);
        $user->update(['status' => $status]);
        $this->audit->log($request->user()?->id, 'users.status_update', 'users', $user, $old, $this->safe($user), $request);
        return $user->load(['roles', 'branch']);
    }

    public function resetPassword(User $user, string $password, Request $request): void
    {
        $this->findForActor($user, $request->user());
        $user->update(['password' => $password]);
        $this->audit->log($request->user()?->id, 'users.password_reset', 'users', $user, null, null, $request);
    }

    public function changeOwnPassword(User $user, string $currentPassword, string $newPassword, Request $request): void
    {
        if (! Hash::check($currentPassword, $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'Current password is incorrect.']);
        }
        $user->update(['password' => $newPassword]);
        $this->audit->log($user->id, 'users.password_change', 'users', $user, null, null, $request);
    }

    public function safe(User $user): array
    {
        return $user->only(['id','name','email','username','phone','branch_id','status']);
    }
}
