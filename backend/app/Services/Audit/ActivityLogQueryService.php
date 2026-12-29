<?php

namespace App\Services\Audit;

use App\Models\ActivityLog;
use App\Models\User;
use App\Services\Auth\PermissionService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class ActivityLogQueryService
{
    public function __construct(private readonly PermissionService $permissions) {}

    public function list(array $filters, User $actor): LengthAwarePaginator
    {
        $scoped = $this->accessibleBranchId($actor);
        if ($scoped && ! empty($filters['branch_id']) && $filters['branch_id'] !== $scoped) {
            throw new AccessDeniedHttpException('Forbidden.');
        }

        $query = ActivityLog::query()->with(['user', 'branch']);
        if ($scoped) {
            $query->where('branch_id', $scoped);
        } elseif (! empty($filters['branch_id'])) {
            $query->where('branch_id', $filters['branch_id']);
        }

        if (! empty($filters['module'])) $query->where('module', $filters['module']);
        if (! empty($filters['action'])) $query->where('action', $filters['action']);
        if (! empty($filters['user_id'])) $query->where('user_id', $filters['user_id']);
        if (! empty($filters['record_type'])) $query->where('record_type', $filters['record_type']);
        if (! empty($filters['record_id'])) $query->where('record_id', $filters['record_id']);
        if (! empty($filters['from'])) $query->where('occurred_at', '>=', $filters['from']);
        if (! empty($filters['to'])) $query->where('occurred_at', '<=', $filters['to']);
        if (! empty($filters['search'])) {
            $s = $filters['search'];
            $query->where(fn ($q) => $q->where('action', 'like', "%{$s}%")
                ->orWhere('module', 'like', "%{$s}%")
                ->orWhere('record_type', 'like', "%{$s}%"));
        }

        return $query->latest('occurred_at')->latest()->paginate(min((int) ($filters['per_page'] ?? 15), 100));
    }

    public function findForActor(ActivityLog $log, User $actor): ActivityLog
    {
        $scoped = $this->accessibleBranchId($actor);
        if ($scoped && (string) $log->branch_id !== (string) $scoped) {
            throw new AccessDeniedHttpException('Forbidden.');
        }
        return $log->load(['user', 'branch']);
    }

    private function accessibleBranchId(User $actor): ?string
    {
        return $this->permissions->userHasPermission($actor, 'activity_logs.view_all')
            ? null
            : $actor->branch_id;
    }
}
