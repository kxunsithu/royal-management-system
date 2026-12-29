<?php

namespace App\Services\Report;

use App\Enums\FinancialTransactionDirection;
use App\Enums\FinancialTransactionStatus;
use App\Models\Attendance;
use App\Models\Branch;
use App\Models\Delivery;
use App\Models\DutySession;
use App\Models\Expense;
use App\Models\FinancialTransaction;
use App\Models\Parcel;
use App\Models\Payment;
use App\Models\Shipment;
use App\Models\StaffLocation;
use App\Models\User;
use App\Services\Auth\PermissionService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class ReportService
{
    public function __construct(private readonly PermissionService $permissions) {}

    public function overview(array $filters, User $actor): array
    {
        $scoped = $this->scopedBranchId($actor);
        $branchId = $this->resolveBranchFilter($filters['branch_id'] ?? null, $scoped);
        $from = $this->from($filters);
        $to = $this->to($filters);

        $parcels = Parcel::query();
        $deliveries = Delivery::query();
        $shipments = Shipment::query();
        $payments = Payment::query();
        $expenses = Expense::query();
        $tx = FinancialTransaction::query()->where('status', FinancialTransactionStatus::Confirmed);

        $this->applyBranch($parcels, 'branch_id', $branchId);
        $this->applyBranch($deliveries, 'branch_id', $branchId);
        $this->applyShipmentBranch($shipments, $branchId);
        $this->applyBranch($payments, 'branch_id', $branchId);
        $this->applyBranch($expenses, 'branch_id', $branchId);
        $this->applyBranch($tx, 'branch_id', $branchId);

        $this->applyDateRange($parcels, 'created_at', $from, $to);
        $this->applyDateRange($deliveries, 'created_at', $from, $to);
        $this->applyDateRange($shipments, 'created_at', $from, $to);
        $this->applyDateRange($payments, 'paid_at', $from, $to);
        $this->applyDateRange($expenses, 'incurred_at', $from, $to);
        $this->applyDateRange($tx, 'occurred_at', $from, $to);

        $income = (clone $tx)->where('direction', FinancialTransactionDirection::In)->sum('amount');
        $expenseTotal = (clone $tx)->where('direction', FinancialTransactionDirection::Out)->sum('amount');

        return [
            'filters' => ['branch_id' => $branchId, 'from' => $from?->toDateString(), 'to' => $to?->toDateString()],
            'totals' => [
                'parcels' => (clone $parcels)->count(),
                'deliveries' => (clone $deliveries)->count(),
                'shipments' => (clone $shipments)->count(),
                'payments' => (clone $payments)->count(),
                'expenses' => (clone $expenses)->count(),
                'income' => $this->money($income),
                'expense' => $this->money($expenseTotal),
                'net' => $this->money(((float) $income) - ((float) $expenseTotal)),
            ],
            'parcels_by_status' => $this->groupCounts($parcels, 'status'),
            'deliveries_by_status' => $this->groupCounts($deliveries, 'status'),
            'shipments_by_status' => $this->groupCounts($shipments, 'status'),
        ];
    }

    public function branchSummary(array $filters, User $actor): Collection
    {
        $scoped = $this->scopedBranchId($actor);
        $from = $this->from($filters);
        $to = $this->to($filters);

        $branches = Branch::query()->orderBy('name');
        if ($scoped) {
            $branches->where('id', $scoped);
        } elseif (! empty($filters['branch_id'])) {
            $branches->where('id', $filters['branch_id']);
        }

        return $branches->get()->map(function (Branch $branch) use ($from, $to) {
            $income = FinancialTransaction::query()
                ->where('branch_id', $branch->id)
                ->where('status', FinancialTransactionStatus::Confirmed)
                ->where('direction', FinancialTransactionDirection::In);
            $expense = FinancialTransaction::query()
                ->where('branch_id', $branch->id)
                ->where('status', FinancialTransactionStatus::Confirmed)
                ->where('direction', FinancialTransactionDirection::Out);
            $this->applyDateRange($income, 'occurred_at', $from, $to);
            $this->applyDateRange($expense, 'occurred_at', $from, $to);

            $parcels = Parcel::query()->where('branch_id', $branch->id);
            $deliveries = Delivery::query()->where('branch_id', $branch->id);
            $this->applyDateRange($parcels, 'created_at', $from, $to);
            $this->applyDateRange($deliveries, 'created_at', $from, $to);

            return [
                'branch_id' => $branch->id,
                'branch_code' => $branch->code,
                'branch_name' => $branch->name,
                'parcels' => (clone $parcels)->count(),
                'deliveries' => (clone $deliveries)->count(),
                'income' => $this->money((clone $income)->sum('amount')),
                'expense' => $this->money((clone $expense)->sum('amount')),
                'net' => $this->money(((float) (clone $income)->sum('amount')) - ((float) (clone $expense)->sum('amount'))),
            ];
        })->values();
    }

    public function financeSummary(array $filters, User $actor): array
    {
        $scoped = $this->scopedBranchId($actor);
        $branchId = $this->resolveBranchFilter($filters['branch_id'] ?? null, $scoped);
        $from = $this->from($filters);
        $to = $this->to($filters);

        $tx = FinancialTransaction::query()->where('status', FinancialTransactionStatus::Confirmed);
        $this->applyBranch($tx, 'branch_id', $branchId);
        $this->applyDateRange($tx, 'occurred_at', $from, $to);

        $income = (float) (clone $tx)->where('direction', FinancialTransactionDirection::In)->sum('amount');
        $expense = (float) (clone $tx)->where('direction', FinancialTransactionDirection::Out)->sum('amount');

        $byType = (clone $tx)
            ->selectRaw('type, direction, SUM(amount) as total, COUNT(*) as count')
            ->groupBy('type', 'direction')
            ->orderBy('type')
            ->get()
            ->map(fn ($row) => [
                'type' => $row->type,
                'direction' => $row->direction,
                'total' => $this->money($row->total),
                'count' => (int) $row->count,
            ])->values();

        $daily = (clone $tx)
            ->selectRaw('DATE(occurred_at) as day, direction, SUM(amount) as total')
            ->groupBy('day', 'direction')
            ->orderBy('day')
            ->get()
            ->groupBy('day')
            ->map(function ($rows, $day) {
                $income = (float) $rows->where('direction', FinancialTransactionDirection::In->value)->sum('total');
                $expense = (float) $rows->where('direction', FinancialTransactionDirection::Out->value)->sum('total');
                return [
                    'date' => $day,
                    'income' => $this->money($income),
                    'expense' => $this->money($expense),
                    'net' => $this->money($income - $expense),
                ];
            })->values();

        return [
            'filters' => ['branch_id' => $branchId, 'from' => $from?->toDateString(), 'to' => $to?->toDateString()],
            'totals' => [
                'income' => $this->money($income),
                'expense' => $this->money($expense),
                'net' => $this->money($income - $expense),
            ],
            'by_type' => $byType,
            'daily' => $daily,
        ];
    }

    public function employeeReport(array $filters, User $actor): Collection
    {
        $scoped = $this->scopedBranchId($actor);
        $branchId = $this->resolveBranchFilter($filters['branch_id'] ?? null, $scoped) ?? $scoped;
        $from = $this->from($filters);
        $to = $this->to($filters);

        $users = User::query()->with(['branch', 'roles'])->orderBy('name');
        if ($branchId) $users->where('branch_id', $branchId);
        if (! empty($filters['user_id'])) $users->where('id', $filters['user_id']);

        return $users->get()->map(function (User $user) use ($branchId, $from, $to) {
            $attendances = Attendance::query()->where('user_id', $user->id);
            $duties = DutySession::query()->where('user_id', $user->id);
            $deliveries = Delivery::query()->where('assigned_to', $user->id);
            $locations = StaffLocation::query()->where('user_id', $user->id);
            $this->applyBranch($attendances, 'branch_id', $branchId);
            $this->applyBranch($duties, 'branch_id', $branchId);
            $this->applyBranch($deliveries, 'branch_id', $branchId);
            $this->applyDateRange($attendances, 'work_date', $from, $to);
            $this->applyDateRange($duties, 'started_at', $from, $to);
            $this->applyDateRange($deliveries, 'created_at', $from, $to);
            $this->applyDateRange($locations, 'recorded_at', $from, $to);

            $minutes = (float) (clone $attendances)->sum('worked_minutes');
            $lastActivity = \App\Models\ActivityLog::query()
                ->where('user_id', $user->id)
                ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
                ->latest('occurred_at')
                ->value('occurred_at');

            return [
                'user_id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'branch_id' => $user->branch_id,
                'branch_code' => $user->branch?->code,
                'branch_name' => $user->branch?->name,
                'roles' => $user->roles->pluck('name')->values()->all(),
                'attendance_days' => (clone $attendances)->whereNotNull('checked_in_at')->count(),
                'worked_minutes' => (int) $minutes,
                'worked_hours' => number_format($minutes / 60, 2, '.', ''),
                'attendance_by_status' => $this->groupCounts(clone $attendances, 'status'),
                'duty_sessions' => (clone $duties)->count(),
                'deliveries_assigned' => (clone $deliveries)->count(),
                'deliveries_completed' => (clone $deliveries)->where('status', 'delivered')->count(),
                'deliveries_failed' => (clone $deliveries)->where('status', 'failed')->count(),
                'location_records' => (clone $locations)->count(),
                'last_activity_at' => $lastActivity,
            ];
        })->values();
    }

    public function attendanceReport(array $filters, User $actor): array
    {
        $scoped = $this->scopedBranchId($actor);
        $branchId = $this->resolveBranchFilter($filters['branch_id'] ?? null, $scoped);
        $from = $this->from($filters);
        $to = $this->to($filters);

        $query = Attendance::query()->with(['user', 'branch']);
        $this->applyBranch($query, 'branch_id', $branchId);
        $this->applyDateRange($query, 'work_date', $from, $to);
        if (! empty($filters['user_id'])) $query->where('user_id', $filters['user_id']);

        $minutes = (float) (clone $query)->sum('worked_minutes');
        $byDate = (clone $query)
            ->selectRaw('DATE(work_date) as day, status, COUNT(*) as aggregate, SUM(worked_minutes) as minutes')
            ->groupBy('day', 'status')
            ->orderBy('day')
            ->get()
            ->groupBy('day')
            ->map(function ($rows, $day) {
                $statuses = $rows->mapWithKeys(fn ($row) => [
                    $row->status?->value ?? $row->status => (int) $row->aggregate,
                ])->all();
                return [
                    'date' => $day,
                    'total' => array_sum($statuses),
                    'worked_minutes' => (int) $rows->sum('minutes'),
                    'by_status' => $statuses,
                ];
            })->values();

        $records = (clone $query)->latest('work_date')->limit(200)->get()->map(fn (Attendance $a) => [
            'id' => $a->id,
            'user_id' => $a->user_id,
            'user_name' => $a->user?->name,
            'branch_id' => $a->branch_id,
            'branch_name' => $a->branch?->name,
            'work_date' => $a->work_date?->toDateString(),
            'status' => $a->status?->value ?? $a->status,
            'checked_in_at' => $a->checked_in_at,
            'checked_out_at' => $a->checked_out_at,
            'worked_minutes' => $a->worked_minutes,
        ])->values();

        return [
            'filters' => [
                'branch_id' => $branchId,
                'user_id' => $filters['user_id'] ?? null,
                'from' => $from?->toDateString(),
                'to' => $to?->toDateString(),
            ],
            'totals' => [
                'records' => (clone $query)->count(),
                'checked_in' => (clone $query)->whereNotNull('checked_in_at')->count(),
                'checked_out' => (clone $query)->whereNotNull('checked_out_at')->count(),
                'worked_minutes' => (int) $minutes,
                'worked_hours' => number_format($minutes / 60, 2, '.', ''),
            ],
            'by_status' => $this->groupCounts(clone $query, 'status'),
            'by_date' => $byDate,
            'records' => $records,
        ];
    }

    public function locationActivityReport(array $filters, User $actor): array
    {
        $scoped = $this->scopedBranchId($actor);
        $branchId = $this->resolveBranchFilter($filters['branch_id'] ?? null, $scoped);
        $from = $this->from($filters);
        $to = $this->to($filters);

        $locations = StaffLocation::query()->with('user');
        $duties = DutySession::query();
        if ($branchId) {
            $locations->whereHas('user', fn ($q) => $q->where('branch_id', $branchId));
            $duties->where('branch_id', $branchId);
        }
        $this->applyDateRange($locations, 'recorded_at', $from, $to);
        $this->applyDateRange($duties, 'started_at', $from, $to);
        if (! empty($filters['user_id'])) {
            $locations->where('user_id', $filters['user_id']);
            $duties->where('user_id', $filters['user_id']);
        }

        $byUser = (clone $locations)
            ->selectRaw('user_id, COUNT(*) as records, MIN(recorded_at) as first_recorded_at, MAX(recorded_at) as last_recorded_at')
            ->groupBy('user_id')
            ->orderByDesc('records')
            ->get()
            ->map(function ($row) {
                $user = User::query()->with('branch')->find($row->user_id);
                return [
                    'user_id' => $row->user_id,
                    'user_name' => $user?->name,
                    'branch_id' => $user?->branch_id,
                    'branch_code' => $user?->branch?->code,
                    'records' => (int) $row->records,
                    'first_recorded_at' => $row->first_recorded_at,
                    'last_recorded_at' => $row->last_recorded_at,
                ];
            })->values();

        $byDate = (clone $locations)
            ->selectRaw('DATE(recorded_at) as day, COUNT(*) as records')
            ->groupBy('day')
            ->orderBy('day')
            ->get()
            ->map(fn ($row) => ['date' => $row->day, 'records' => (int) $row->records])
            ->values();

        return [
            'filters' => [
                'branch_id' => $branchId,
                'user_id' => $filters['user_id'] ?? null,
                'from' => $from?->toDateString(),
                'to' => $to?->toDateString(),
            ],
            'totals' => [
                'location_records' => (clone $locations)->count(),
                'active_users' => $byUser->count(),
                'duty_sessions' => (clone $duties)->count(),
                'active_tracking_sessions' => \App\Models\DeliveryTrackingSession::query()
                    ->where('status', \App\Enums\DeliveryTrackingSessionStatus::Active)
                    ->when($branchId, fn ($q) => $q->whereHas('delivery', fn ($d) => $d->where('branch_id', $branchId)))
                    ->when(! empty($filters['user_id']), fn ($q) => $q->where('user_id', $filters['user_id']))
                    ->count(),
            ],
            'by_user' => $byUser,
            'by_date' => $byDate,
        ];
    }

    public function export(string $report, array $filters, User $actor): array
    {
        $rows = match ($report) {
            'overview' => [$this->flattenOverview($this->overview($filters, $actor))],
            'branches' => $this->branchSummary($filters, $actor)->all(),
            'finance' => $this->financeSummary($filters, $actor)['by_type']->all(),
            'employees' => $this->employeeReport($filters, $actor)->all(),
            'attendance' => $this->attendanceReport($filters, $actor)['records']->all(),
            'location-activity' => $this->locationActivityReport($filters, $actor)['by_user']->all(),
            default => throw new AccessDeniedHttpException('Unsupported report.'),
        };

        $filename = $report . '-report-' . now()->format('Ymd-His') . '.csv';
        return ['filename' => $filename, 'rows' => $rows];
    }

    private function flattenOverview(array $overview): array
    {
        $row = ['from' => $overview['filters']['from'], 'to' => $overview['filters']['to'], 'branch_id' => $overview['filters']['branch_id']];
        foreach ($overview['totals'] as $key => $value) {
            $row['total_' . $key] = $value;
        }
        return $row;
    }

    private function scopedBranchId(User $actor): ?string
    {
        return $this->permissions->userHasPermission($actor, 'reports.view_all') ? null : $actor->branch_id;
    }

    private function resolveBranchFilter(?string $branchId, ?string $scoped): ?string
    {
        if ($scoped) {
            if ($branchId && $branchId !== $scoped) {
                throw new AccessDeniedHttpException('Forbidden.');
            }
            return $scoped;
        }
        return $branchId;
    }

    private function applyBranch($query, string $column, ?string $branchId): void
    {
        if ($branchId) $query->where($column, $branchId);
    }

    private function applyShipmentBranch($query, ?string $branchId): void
    {
        if (! $branchId) return;
        $query->where(fn ($q) => $q->where('origin_branch_id', $branchId)->orWhere('destination_branch_id', $branchId));
    }

    private function applyDateRange($query, string $column, ?Carbon $from, ?Carbon $to): void
    {
        if ($from) $query->where($column, '>=', $from);
        if ($to) $query->where($column, '<=', $to);
    }

    private function from(array $filters): ?Carbon
    {
        return ! empty($filters['from']) ? Carbon::parse($filters['from'])->startOfDay() : null;
    }

    private function to(array $filters): ?Carbon
    {
        return ! empty($filters['to']) ? Carbon::parse($filters['to'])->endOfDay() : null;
    }

    private function groupCounts($query, string $column): array
    {
        return (clone $query)
            ->selectRaw($column . ' as key_name, COUNT(*) as aggregate')
            ->groupBy($column)
            ->pluck('aggregate', 'key_name')
            ->toArray();
    }

    private function money(mixed $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}
