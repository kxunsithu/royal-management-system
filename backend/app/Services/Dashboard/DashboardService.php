<?php

namespace App\Services\Dashboard;

use App\Enums\DeliveryStatus;
use App\Enums\DeliveryTrackingSessionStatus;
use App\Enums\DutySessionStatus;
use App\Enums\FinancialTransactionDirection;
use App\Enums\FinancialTransactionStatus;
use App\Models\ActivityLog;
use App\Models\Delivery;
use App\Models\DeliveryTrackingSession;
use App\Models\DutySession;
use App\Models\FinancialTransaction;
use App\Models\Parcel;
use App\Models\StaffLocation;
use App\Models\User;
use App\Services\Auth\PermissionService;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class DashboardService
{
    public function __construct(private readonly PermissionService $permissions) {}

    public function overview(array $filters, User $actor): array
    {
        $scoped = $this->permissions->userHasPermission($actor, 'dashboard.view_all')
            ? null
            : $actor->branch_id;
        $branchId = $filters['branch_id'] ?? null;
        if ($scoped && $branchId && $branchId !== $scoped) {
            throw new AccessDeniedHttpException('Forbidden.');
        }
        $branchId ??= $scoped;
        $today = Carbon::today();

        $parcels = Parcel::query();
        $deliveries = Delivery::query();
        $dutySessions = DutySession::query();
        $trackingSessions = DeliveryTrackingSession::query();
        $transactions = FinancialTransaction::query()
            ->where('status', FinancialTransactionStatus::Confirmed)
            ->whereDate('occurred_at', $today->toDateString());
        $locations = StaffLocation::query()->whereDate('recorded_at', $today->toDateString());
        $activity = ActivityLog::query();

        $this->applyBranch($parcels, 'branch_id', $branchId);
        $this->applyBranch($deliveries, 'branch_id', $branchId);
        $this->applyBranch($dutySessions, 'branch_id', $branchId);
        $this->applyBranch($activity, 'branch_id', $branchId);
        if ($branchId) {
            $trackingSessions->whereHas('delivery', fn ($q) => $q->where('branch_id', $branchId));
            $locations->whereHas('user', fn ($q) => $q->where('branch_id', $branchId));
        }

        $income = (float) (clone $transactions)->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->where('direction', FinancialTransactionDirection::In)->sum('amount');
        $expense = (float) (clone $transactions)->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->where('direction', FinancialTransactionDirection::Out)->sum('amount');

        return [
            'filters' => ['branch_id' => $branchId, 'date' => $today->toDateString()],
            'today' => [
                'parcels_created' => (clone $parcels)->whereDate('created_at', $today)->count(),
                'deliveries_created' => (clone $deliveries)->whereDate('created_at', $today)->count(),
                'locations_recorded' => (clone $locations)->count(),
                'income' => $this->money($income),
                'expense' => $this->money($expense),
                'net' => $this->money($income - $expense),
            ],
            'active' => [
                'duty_sessions' => (clone $dutySessions)->where('status', DutySessionStatus::Active)->count(),
                'delivery_tracking_sessions' => (clone $trackingSessions)->where('status', DeliveryTrackingSessionStatus::Active)->count(),
                'deliveries_in_progress' => (clone $deliveries)->where('status', DeliveryStatus::InProgress)->count(),
                'deliveries_pending' => (clone $deliveries)->where('status', DeliveryStatus::Pending)->count(),
            ],
            'parcels_by_status' => (clone $parcels)
                ->selectRaw('status as key_name, COUNT(*) as aggregate')
                ->groupBy('status')
                ->pluck('aggregate', 'key_name')
                ->toArray(),
            'recent_activity' => (clone $activity)
                ->with(['user', 'branch'])
                ->latest('occurred_at')
                ->limit(10)
                ->get()
                ->map(fn (ActivityLog $log) => [
                    'id' => $log->id,
                    'action' => $log->action,
                    'module' => $log->module,
                    'user_id' => $log->user_id,
                    'branch_id' => $log->branch_id,
                    'occurred_at' => $log->occurred_at,
                ])->all(),
        ];
    }

    private function applyBranch($query, string $column, ?string $branchId): void
    {
        if ($branchId) {
            $query->where($column, $branchId);
        }
    }

    private function money(float $value): string
    {
        return number_format($value, 2, '.', '');
    }
}
