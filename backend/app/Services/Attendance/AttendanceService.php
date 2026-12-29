<?php

namespace App\Services\Attendance;

use App\Enums\AttendanceStatus;
use App\Enums\DutySessionStatus;
use App\Models\Attendance;
use App\Models\DutySession;
use App\Models\User;
use App\Services\Audit\ActivityLogService;
use App\Services\Auth\PermissionService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class AttendanceService
{
    public function __construct(
        private readonly ActivityLogService $audit,
        private readonly PermissionService $permissions,
    ) {}

    public function list(array $filters, User $actor): LengthAwarePaginator
    {
        $query = Attendance::query()->with(['user', 'branch', 'dutySession']);
        $this->applyScope($query, $actor);

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['user_id'])) {
            $query->where('user_id', $filters['user_id']);
        }
        if (! empty($filters['branch_id'])) {
            $scoped = $this->scopedBranchId($actor);
            if ($scoped && $filters['branch_id'] !== $scoped) {
                throw new AccessDeniedHttpException('Forbidden.');
            }
            $query->where('branch_id', $filters['branch_id']);
        }
        if (! empty($filters['from'])) {
            $query->whereDate('work_date', '>=', $filters['from']);
        }
        if (! empty($filters['to'])) {
            $query->whereDate('work_date', '<=', $filters['to']);
        }

        return $query->latest('work_date')->latest('checked_in_at')->paginate(min((int) ($filters['per_page'] ?? 15), 100));
    }

    public function findForActor(Attendance $attendance, User $actor): Attendance
    {
        if (! $this->isAccessible($attendance, $actor)) {
            throw new AccessDeniedHttpException('Forbidden.');
        }
        return $attendance->load(['user', 'branch', 'dutySession']);
    }

    public function checkIn(array $data, Request $request): Attendance
    {
        return DB::transaction(function () use ($data, $request) {
            $actor = $request->user();
            $target = $this->resolveTargetUser($data['user_id'] ?? $actor->id);
            $branchId = $data['branch_id'] ?? $target->branch_id;
            if (! $branchId) {
                throw ValidationException::withMessages(['branch_id' => 'User must be assigned to a branch.']);
            }
            $this->assertActorMayModify($actor, $target, $branchId);

            $workDate = $data['work_date'] ?? now()->toDateString();
            $this->assertNoDuplicate($target->id, $workDate);
            $dutySessionId = $this->resolveDutySession($data['duty_session_id'] ?? null, $target->id, $branchId);

            $attendance = Attendance::query()->create([
                'user_id' => $target->id,
                'branch_id' => $branchId,
                'duty_session_id' => $dutySessionId,
                'work_date' => $workDate,
                'status' => $data['status'] ?? AttendanceStatus::Present,
                'checked_in_at' => now(),
                'check_in_lat' => $data['latitude'] ?? null,
                'check_in_lng' => $data['longitude'] ?? null,
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor->id,
            ]);
            $attendance->load(['user', 'branch', 'dutySession']);
            $this->audit->log($actor->id, 'attendance.check_in', 'attendance', $attendance, null, $this->safe($attendance), $request);
            return $attendance;
        });
    }

    public function checkOut(Attendance $attendance, array $data, Request $request): Attendance
    {
        return DB::transaction(function () use ($attendance, $data, $request) {
            $attendance = Attendance::query()->lockForUpdate()->findOrFail($attendance->id);
            $actor = $request->user();
            $this->assertActorMayModify($actor, $attendance->user, $attendance->branch_id);

            if (! $attendance->checked_in_at) {
                throw ValidationException::withMessages(['attendance' => 'Attendance has not been checked in.']);
            }
            if ($attendance->checked_out_at) {
                throw ValidationException::withMessages(['attendance' => 'Attendance has already been checked out.']);
            }

            $old = $this->safe($attendance);
            $checkedOutAt = now();
            $workedMinutes = max(0, (int) $checkedOutAt->diffInMinutes($attendance->checked_in_at));
            $attendance->update([
                'checked_out_at' => $checkedOutAt,
                'worked_minutes' => $workedMinutes,
                'check_out_lat' => $data['latitude'] ?? null,
                'check_out_lng' => $data['longitude'] ?? null,
                'status' => $data['status'] ?? $attendance->status,
                'notes' => array_key_exists('notes', $data) ? $data['notes'] : $attendance->notes,
                'updated_by' => $actor->id,
            ]);
            $attendance->load(['user', 'branch', 'dutySession']);
            $this->audit->log($actor->id, 'attendance.check_out', 'attendance', $attendance, $old, $this->safe($attendance), $request);
            return $attendance;
        });
    }

    public function store(array $data, Request $request): Attendance
    {
        return DB::transaction(function () use ($data, $request) {
            $actor = $request->user();
            $target = $this->resolveTargetUser($data['user_id']);
            $branchId = $data['branch_id'] ?? $target->branch_id;
            if (! $branchId) {
                throw ValidationException::withMessages(['branch_id' => 'User must be assigned to a branch.']);
            }
            $this->assertActorMayModify($actor, $target, $branchId);
            $this->assertNoDuplicate($target->id, $data['work_date']);

            $attendance = Attendance::query()->create([
                'user_id' => $target->id,
                'branch_id' => $branchId,
                'work_date' => $data['work_date'],
                'status' => $data['status'],
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor->id,
            ]);
            $attendance->load(['user', 'branch', 'dutySession']);
            $this->audit->log($actor->id, 'attendance.create', 'attendance', $attendance, null, $this->safe($attendance), $request);
            return $attendance;
        });
    }

    public function update(Attendance $attendance, array $data, Request $request): Attendance
    {
        return DB::transaction(function () use ($attendance, $data, $request) {
            $attendance = Attendance::query()->lockForUpdate()->findOrFail($attendance->id);
            $this->assertActorMayModify($request->user(), $attendance->user, $attendance->branch_id);

            $attributes = ['updated_by' => $request->user()?->id];
            if (array_key_exists('status', $data)) $attributes['status'] = $data['status'];
            if (array_key_exists('notes', $data)) $attributes['notes'] = $data['notes'];
            if (array_key_exists('duty_session_id', $data)) {
                $attributes['duty_session_id'] = $this->resolveDutySession(
                    $data['duty_session_id'],
                    $attendance->user_id,
                    $attendance->branch_id,
                );
            }

            $old = $this->safe($attendance);
            $attendance->update($attributes);
            $attendance->load(['user', 'branch', 'dutySession']);
            $this->audit->log($request->user()?->id, 'attendance.update', 'attendance', $attendance, $old, $this->safe($attendance), $request);
            return $attendance;
        });
    }

    public function destroy(Attendance $attendance, Request $request): void
    {
        DB::transaction(function () use ($attendance, $request) {
            $attendance = Attendance::query()->lockForUpdate()->findOrFail($attendance->id);
            $this->assertActorMayModify($request->user(), $attendance->user, $attendance->branch_id);
            if ($attendance->checked_in_at) {
                throw ValidationException::withMessages(['attendance' => 'Checked-in attendance cannot be deleted.']);
            }
            $old = $this->safe($attendance);
            $this->audit->log($request->user()?->id, 'attendance.delete', 'attendance', $attendance, $old, null, $request);
            $attendance->delete();
        });
    }

    private function resolveTargetUser(string $id): User
    {
        $user = User::query()->findOrFail($id);
        if ($user->status !== 'active') {
            throw ValidationException::withMessages(['user_id' => 'Target user must be active.']);
        }
        return $user;
    }

    private function assertNoDuplicate(string $userId, string $workDate): void
    {
        if (Attendance::query()->where('user_id', $userId)->where('work_date', $workDate)->exists()) {
            throw ValidationException::withMessages(['work_date' => 'Attendance already exists for this user and date.']);
        }
    }

    private function resolveDutySession(?string $dutySessionId, string $userId, string $branchId): ?string
    {
        if ($dutySessionId) {
            $session = DutySession::query()->findOrFail($dutySessionId);
            if ($session->user_id !== $userId || $session->branch_id !== $branchId) {
                throw ValidationException::withMessages(['duty_session_id' => 'Duty session must belong to this user and branch.']);
            }
            return $session->id;
        }

        $active = DutySession::query()
            ->where('user_id', $userId)
            ->where('branch_id', $branchId)
            ->where('status', DutySessionStatus::Active)
            ->first();
        return $active?->id;
    }

    private function assertActorMayModify(User $actor, User $target, string $branchId): void
    {
        if ($actor->id === $target->id) {
            if ($actor->branch_id && $actor->branch_id !== $branchId) {
                throw new AccessDeniedHttpException('Forbidden.');
            }
            return;
        }
        if (! $this->permissions->userHasPermission($actor, 'attendance.manage')) {
            throw new AccessDeniedHttpException('Forbidden.');
        }
        if ($this->permissions->userHasPermission($actor, 'attendance.view_all')) {
            return;
        }
        if ($this->permissions->userHasPermission($actor, 'attendance.view_branch')
            && (string) $actor->branch_id === (string) $branchId) {
            return;
        }
        throw new AccessDeniedHttpException('Forbidden.');
    }

    private function scopedBranchId(User $actor): ?string
    {
        return $this->permissions->userHasPermission($actor, 'attendance.view_all') ? null : $actor->branch_id;
    }

    private function applyScope($query, User $actor): void
    {
        if ($this->permissions->userHasPermission($actor, 'attendance.view_all')) {
            return;
        }
        if ($this->permissions->userHasPermission($actor, 'attendance.view_branch')) {
            $query->where('branch_id', $actor->branch_id);
            return;
        }
        $query->where('user_id', $actor->id);
    }

    private function isAccessible(Attendance $attendance, User $actor): bool
    {
        if ($this->permissions->userHasPermission($actor, 'attendance.view_all')) {
            return true;
        }
        if ($this->permissions->userHasPermission($actor, 'attendance.view_branch')) {
            return $attendance->branch_id === $actor->branch_id;
        }
        return $attendance->user_id === $actor->id;
    }

    private function safe(Attendance $attendance): array
    {
        return $attendance->only([
            'id', 'user_id', 'branch_id', 'duty_session_id', 'work_date', 'status',
            'checked_in_at', 'checked_out_at', 'worked_minutes', 'notes',
        ]);
    }
}
