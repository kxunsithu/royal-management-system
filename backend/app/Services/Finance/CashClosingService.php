<?php

namespace App\Services\Finance;

use App\Enums\CashClosingStatus;
use App\Enums\FinancialTransactionDirection;
use App\Enums\FinancialTransactionStatus;
use App\Models\CashClosing;
use App\Models\FinancialTransaction;
use App\Models\User;
use App\Services\Audit\ActivityLogService;
use App\Services\Branch\BranchScopeService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class CashClosingService
{
    public function __construct(
        private readonly ActivityLogService $audit,
        private readonly BranchScopeService $scope,
    ) {}

    public function list(array $filters, User $actor): LengthAwarePaginator
    {
        $query = CashClosing::query()->with(['branch', 'closedBy']);
        $scoped = $this->scope->accessibleModuleBranchId($actor, 'cash_closings');
        if ($scoped) $query->where('branch_id', $scoped);
        if (! empty($filters['status'])) $query->where('status', $filters['status']);
        if (! empty($filters['branch_id'])) $query->where('branch_id', $filters['branch_id']);
        if (! empty($filters['business_date'])) $query->whereDate('business_date', $filters['business_date']);
        return $query->latest('business_date')->paginate(min((int) ($filters['per_page'] ?? 15), 100));
    }

    public function findForActor(CashClosing $closing, User $actor): CashClosing
    {
        $scoped = $this->scope->accessibleModuleBranchId($actor, 'cash_closings');
        if ($scoped && (string) $closing->branch_id !== (string) $scoped) {
            throw new AccessDeniedHttpException('Forbidden.');
        }
        return $closing->load(['branch', 'closedBy']);
    }

    public function create(array $data, Request $request): CashClosing
    {
        return DB::transaction(function () use ($data, $request) {
            $actor = $request->user();
            $branchId = $data['branch_id'] ?? $actor->branch_id;
            if (! $branchId) throw ValidationException::withMessages(['branch_id' => 'Branch is required.']);
            $scoped = $this->scope->accessibleModuleBranchId($actor, 'cash_closings');
            if ($scoped && (string) $branchId !== (string) $scoped) throw new AccessDeniedHttpException('Forbidden.');

            $totals = $this->totalsFor($branchId, $data['business_date']);
            $opening = (float) ($data['opening_balance'] ?? 0);
            $counted = (float) $data['counted_cash'];
            $expected = $opening + $totals['income'] - $totals['expense'];

            $closing = CashClosing::query()->create([
                'branch_id' => $branchId,
                'closed_by' => $actor->id,
                'approved_by' => null,
                'business_date' => $data['business_date'],
                'opening_balance' => $opening,
                'total_income' => $totals['income'],
                'total_expense' => $totals['expense'],
                'expected_cash' => $expected,
                'counted_cash' => $counted,
                'difference' => $counted - $expected,
                'status' => CashClosingStatus::Draft,
                'notes' => $data['notes'] ?? null,
                'closed_at' => null,
            ]);
            $closing->load(['branch', 'closedBy']);
            $this->audit->log($actor?->id, 'cash_closings.create', 'cash_closings', $closing, null, $this->safe($closing), $request);
            return $closing;
        });
    }

    public function update(CashClosing $closing, array $data, Request $request): CashClosing
    {
        return DB::transaction(function () use ($closing, $data, $request) {
            $closing = CashClosing::query()->lockForUpdate()->findOrFail($closing->id);
            $this->findForActor($closing, $request->user());
            if ($closing->status !== CashClosingStatus::Draft) {
                throw ValidationException::withMessages(['status' => 'Only draft cash closings can be updated.']);
            }
            $totals = $this->totalsFor($closing->branch_id, $closing->business_date->toDateString());
            $opening = array_key_exists('opening_balance', $data) ? (float) $data['opening_balance'] : (float) $closing->opening_balance;
            $counted = array_key_exists('counted_cash', $data) ? (float) $data['counted_cash'] : (float) $closing->counted_cash;
            $expected = $opening + $totals['income'] - $totals['expense'];
            $old = $this->safe($closing);
            $closing->update([
                'opening_balance' => $opening,
                'counted_cash' => $counted,
                'total_income' => $totals['income'],
                'total_expense' => $totals['expense'],
                'expected_cash' => $expected,
                'difference' => $counted - $expected,
                'notes' => $data['notes'] ?? $closing->notes,
            ]);
            $closing->load(['branch', 'closedBy']);
            $this->audit->log($request->user()?->id, 'cash_closings.update', 'cash_closings', $closing, $old, $this->safe($closing), $request);
            return $closing;
        });
    }

    public function updateStatus(CashClosing $closing, string $status, ?string $notes, Request $request): CashClosing
    {
        return DB::transaction(function () use ($closing, $status, $notes, $request) {
            $closing = CashClosing::query()->lockForUpdate()->findOrFail($closing->id);
            $this->findForActor($closing, $request->user());
            $to = CashClosingStatus::from($status);
            if (! $closing->status->canTransitionTo($to)) {
                throw ValidationException::withMessages(['status' => "Cannot transition cash closing from {$closing->status->value} to {$to->value}."]);
            }
            $totals = $this->totalsFor($closing->branch_id, $closing->business_date->toDateString());
            $expected = (float) $closing->opening_balance + $totals['income'] - $totals['expense'];
            $old = $this->safe($closing);
            $closing->update([
                'status' => $to,
                'notes' => $notes ?? $closing->notes,
                'total_income' => $totals['income'],
                'total_expense' => $totals['expense'],
                'expected_cash' => $expected,
                'difference' => (float) $closing->counted_cash - $expected,
                'closed_at' => $to === CashClosingStatus::Closed ? now() : $closing->closed_at,
                'approved_by' => $to === CashClosingStatus::Approved ? $request->user()->id : $closing->approved_by,
            ]);
            $closing->load(['branch', 'closedBy']);
            $this->audit->log($request->user()?->id, 'cash_closings.status', 'cash_closings', $closing, $old, $this->safe($closing), $request);
            return $closing;
        });
    }

    public function delete(CashClosing $closing, Request $request): void
    {
        DB::transaction(function () use ($closing, $request) {
            $closing = CashClosing::query()->lockForUpdate()->findOrFail($closing->id);
            $this->findForActor($closing, $request->user());
            if (! in_array($closing->status, [CashClosingStatus::Draft, CashClosingStatus::Voided], true)) {
                throw ValidationException::withMessages(['cash_closing' => 'Only draft or voided cash closings can be deleted.']);
            }
            $old = $this->safe($closing);
            $closing->delete();
            $this->audit->log($request->user()?->id, 'cash_closings.delete', 'cash_closings', $closing, $old, null, $request);
        });
    }

    private function totalsFor(string $branchId, string $businessDate): array
    {
        $income = (float) FinancialTransaction::query()
            ->where('branch_id', $branchId)
            ->whereDate('occurred_at', $businessDate)
            ->where('status', FinancialTransactionStatus::Confirmed)
            ->where('direction', FinancialTransactionDirection::In)
            ->sum('amount');
        $expense = (float) FinancialTransaction::query()
            ->where('branch_id', $branchId)
            ->whereDate('occurred_at', $businessDate)
            ->where('status', FinancialTransactionStatus::Confirmed)
            ->where('direction', FinancialTransactionDirection::Out)
            ->sum('amount');
        return ['income' => $income, 'expense' => $expense];
    }

    private function safe(CashClosing $closing): array
    {
        return $closing->only([
            'id', 'branch_id', 'closed_by', 'approved_by', 'business_date',
            'opening_balance', 'total_income', 'total_expense', 'expected_cash',
            'counted_cash', 'difference', 'status', 'notes', 'closed_at',
        ]);
    }
}
