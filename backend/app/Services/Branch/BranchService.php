<?php

namespace App\Services\Branch;

use App\Models\Branch;
use App\Services\Audit\ActivityLogService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class BranchService
{
    public function __construct(
        private readonly ActivityLogService $audit,
        private readonly BranchScopeService $scope,
    ) {}

    public function list(array $filters, $user): LengthAwarePaginator
    {
        $query = Branch::query();
        $scopedBranchId = $this->scope->accessibleBranchId($user);
        if ($scopedBranchId) {
            $query->where('id', $scopedBranchId);
        }
        if (! empty($filters['search'])) {
            $s = $filters['search'];
            $query->where(function ($q) use ($s) {
                $q->where('name', 'like', "%{$s}%")
                    ->orWhere('code', 'like', "%{$s}%")
                    ->orWhere('phone', 'like', "%{$s}%");
            });
        }
        if (! empty($filters['status'])) $query->where('status', $filters['status']);
        return $query->orderBy('name')->paginate(min((int) ($filters['per_page'] ?? 15), 100));
    }

    public function create(array $data, Request $request): Branch
    {
        return DB::transaction(function () use ($data, $request) {
            $branch = Branch::query()->create([
                'code' => $data['code'],
                'name' => $data['name'],
                'address' => $data['address'] ?? null,
                'phone' => $data['phone'] ?? null,
                'email' => $data['email'] ?? null,
                'latitude' => $data['latitude'] ?? null,
                'longitude' => $data['longitude'] ?? null,
                'status' => $data['status'] ?? 'active',
                'settings' => $data['settings'] ?? null,
            ]);
            $this->audit->log($request->user()?->id, 'branches.create', 'branches', $branch, null, $branch->toArray(), $request);
            return $branch;
        });
    }

    public function findForUser(Branch $branch, $user): Branch
    {
        $scopedBranchId = $this->scope->accessibleBranchId($user);
        if ($scopedBranchId && $branch->id !== $scopedBranchId) {
            throw new AccessDeniedHttpException('Forbidden.');
        }
        return $branch;
    }

    public function update(Branch $branch, array $data, Request $request): Branch
    {
        return DB::transaction(function () use ($branch, $data, $request) {
            $this->findForUser($branch, $request->user());
            $old = $branch->toArray();
            $branch->fill(collect($data)->only(['code','name','address','phone','email','latitude','longitude','status','settings'])->toArray());
            $branch->save();
            $this->audit->log($request->user()?->id, 'branches.update', 'branches', $branch, $old, $branch->toArray(), $request);
            return $branch;
        });
    }

    public function setStatus(Branch $branch, string $status, Request $request): Branch
    {
        $this->findForUser($branch, $request->user());
        $old = $branch->toArray();
        $branch->update(['status' => $status]);
        $this->audit->log($request->user()?->id, 'branches.status_update', 'branches', $branch, $old, $branch->toArray(), $request);
        return $branch;
    }
}
