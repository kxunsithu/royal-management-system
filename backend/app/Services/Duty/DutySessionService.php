<?php

namespace App\Services\Duty;

use App\Enums\DeliveryStatus;
use App\Enums\DutySessionStatus;
use App\Models\Delivery;
use App\Models\DutySession;
use App\Models\User;
use App\Services\Audit\ActivityLogService;
use App\Services\Auth\PermissionService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class DutySessionService
{
    public function __construct(
        private readonly ActivityLogService $audit,
        private readonly PermissionService $permissions,
    ) {}

    public function list(array $filters, User $actor): LengthAwarePaginator
    {
        $query = DutySession::query()->with(['user', 'branch']);
        $this->applyScope($query, $actor);

        if (! empty($filters['status'])) $query->where('status', $filters['status']);
        if (! empty($filters['user_id']) && $this->permissions->userHasPermission($actor, 'duty.view_all')) {
            $query->where('user_id', $filters['user_id']);
        }
        if (! empty($filters['branch_id']) && $this->permissions->userHasPermission($actor, 'duty.view_all')) {
            $query->where('branch_id', $filters['branch_id']);
        }
        return $query->latest('started_at')->paginate(min((int) ($filters['per_page'] ?? 15), 100));
    }

    public function findForActor(DutySession $session, User $actor): DutySession
    {
        if (! $this->isAccessible($session, $actor)) {
            throw new AccessDeniedHttpException('Forbidden.');
        }
        return $session->load(['user', 'branch']);
    }

    public function start(array $data, Request $request): DutySession
    {
        return DB::transaction(function () use ($data, $request) {
            $actor = $request->user();
            $lockedUser = User::query()->lockForUpdate()->findOrFail($actor->id);
            if (! $lockedUser->branch_id) {
                throw ValidationException::withMessages(['branch_id' => 'User must be assigned to a branch to start duty.']);
            }
            if ($this->hasActiveDuty($lockedUser)) {
                throw ValidationException::withMessages(['duty' => 'An active duty session already exists for this user.']);
            }

            $session = DutySession::query()->create([
                'user_id' => $lockedUser->id,
                'branch_id' => $lockedUser->branch_id,
                'started_at' => now(),
                'status' => DutySessionStatus::Active,
                'start_lat' => $data['start_lat'] ?? null,
                'start_lng' => $data['start_lng'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);
            $session->load(['user', 'branch']);
            $this->audit->log($actor->id, 'duty.start', 'duty', $session, null, $this->safe($session), $request);
            return $session;
        });
    }

    public function end(DutySession $session, array $data, Request $request): DutySession
    {
        return DB::transaction(function () use ($session, $data, $request) {
            $session = DutySession::query()->lockForUpdate()->findOrFail($session->id);
            $this->findForActor($session, $request->user());
            if ($session->status !== DutySessionStatus::Active) {
                throw ValidationException::withMessages(['status' => 'Only an active duty session can be ended.']);
            }
            $this->assertNoInProgressDeliveries($session->user_id);

            $old = $this->safe($session);
            $session->update([
                'status' => DutySessionStatus::Ended,
                'ended_at' => now(),
                'end_lat' => $data['end_lat'] ?? null,
                'end_lng' => $data['end_lng'] ?? null,
                'notes' => $data['notes'] ?? $session->notes,
            ]);
            $session->load(['user', 'branch']);
            $this->audit->log($request->user()?->id, 'duty.end', 'duty', $session, $old, $this->safe($session), $request);
            return $session;
        });
    }

    public function cancel(DutySession $session, ?string $reason, Request $request): DutySession
    {
        return DB::transaction(function () use ($session, $reason, $request) {
            $session = DutySession::query()->lockForUpdate()->findOrFail($session->id);
            $this->findForActor($session, $request->user());
            if ($session->status !== DutySessionStatus::Active) {
                throw ValidationException::withMessages(['status' => 'Only an active duty session can be cancelled.']);
            }
            $this->assertNoInProgressDeliveries($session->user_id);

            $old = $this->safe($session);
            $session->update([
                'status' => DutySessionStatus::Cancelled,
                'ended_at' => now(),
                'notes' => $reason ?: $session->notes,
            ]);
            $session->load(['user', 'branch']);
            $this->audit->log($request->user()?->id, 'duty.cancel', 'duty', $session, $old, $this->safe($session), $request);
            return $session;
        });
    }

    public function hasActiveDuty(User $user): bool
    {
        return DutySession::query()->where('user_id', $user->id)->where('status', DutySessionStatus::Active)->exists();
    }

    private function assertNoInProgressDeliveries(string $userId): void
    {
        if (Delivery::query()->where('assigned_to', $userId)->where('status', DeliveryStatus::InProgress)->exists()) {
            throw ValidationException::withMessages(['duty' => 'User has an in-progress delivery and cannot end duty.']);
        }
    }

    private function applyScope($query, User $actor): void
    {
        if ($this->permissions->userHasPermission($actor, 'duty.view_all')) return;
        if ($this->permissions->userHasPermission($actor, 'duty.view_branch')) {
            $query->where('branch_id', $actor->branch_id);
            return;
        }
        $query->where('user_id', $actor->id);
    }

    private function isAccessible(DutySession $session, User $actor): bool
    {
        if ($this->permissions->userHasPermission($actor, 'duty.view_all')) return true;
        if ($this->permissions->userHasPermission($actor, 'duty.view_branch')) {
            return $session->branch_id === $actor->branch_id;
        }
        return $session->user_id === $actor->id;
    }

    private function safe(DutySession $session): array
    {
        return $session->only([
            'id', 'user_id', 'branch_id', 'started_at', 'ended_at', 'status',
            'start_lat', 'start_lng', 'end_lat', 'end_lng', 'notes',
        ]);
    }
}
