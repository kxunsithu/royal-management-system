<?php

namespace App\Services\Finance;

use App\Enums\ExpenseStatus;
use App\Enums\FinancialTransactionDirection;
use App\Enums\FinancialTransactionStatus;
use App\Models\BusinessSetting;
use App\Models\Expense;
use App\Models\FinancialTransaction;
use App\Models\User;
use App\Services\Audit\ActivityLogService;
use App\Services\Branch\BranchScopeService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class ExpenseService
{
    public function __construct(
        private readonly ActivityLogService $audit,
        private readonly BranchScopeService $scope,
    ) {}

    public function list(array $filters, User $actor): LengthAwarePaginator
    {
        $query = Expense::query()->with(['branch', 'creator']);
        $scoped = $this->scope->accessibleModuleBranchId($actor, 'expenses');
        if ($scoped) $query->where('branch_id', $scoped);
        if (! empty($filters['status'])) $query->where('status', $filters['status']);
        if (! empty($filters['category'])) $query->where('category', $filters['category']);
        if (! empty($filters['branch_id'])) $query->where('branch_id', $filters['branch_id']);
        if (! empty($filters['from'])) $query->where('incurred_at', '>=', $filters['from']);
        if (! empty($filters['to'])) $query->where('incurred_at', '<=', $filters['to']);
        if (! empty($filters['search'])) {
            $s = $filters['search'];
            $query->where(fn ($q) => $q->where('category', 'like', "%{$s}%")->orWhere('notes', 'like', "%{$s}%"));
        }
        return $query->latest('incurred_at')->paginate(min((int) ($filters['per_page'] ?? 15), 100));
    }

    public function findForActor(Expense $expense, User $actor): Expense
    {
        $scoped = $this->scope->accessibleModuleBranchId($actor, 'expenses');
        if ($scoped && (string) $expense->branch_id !== (string) $scoped) {
            throw new AccessDeniedHttpException('Forbidden.');
        }
        return $expense->load(['branch', 'creator']);
    }

    public function create(array $data, Request $request): Expense
    {
        return DB::transaction(function () use ($data, $request) {
            $actor = $request->user();
            $branchId = $data['branch_id'] ?? $actor->branch_id;
            if (! $branchId) throw ValidationException::withMessages(['branch_id' => 'Branch is required.']);
            $scoped = $this->scope->accessibleModuleBranchId($actor, 'expenses');
            if ($scoped && (string) $branchId !== (string) $scoped) throw new AccessDeniedHttpException('Forbidden.');

            $status = ExpenseStatus::tryFrom($data['status'] ?? ExpenseStatus::Pending->value) ?? ExpenseStatus::Pending;
            if (! in_array($status, [ExpenseStatus::Pending, ExpenseStatus::Approved], true)) {
                throw ValidationException::withMessages(['status' => 'Expense can only be created as pending or approved.']);
            }

            $expense = Expense::query()->create([
                'branch_id' => $branchId,
                'category' => $data['category'],
                'amount' => $data['amount'],
                'currency_code' => $data['currency_code'] ?? BusinessSetting::query()->value('currency_code') ?? 'MMK',
                'status' => $status,
                'incurred_at' => $data['incurred_at'],
                'created_by' => $actor->id,
                'approved_by' => $status === ExpenseStatus::Approved ? $actor->id : null,
                'receipt_path' => $data['receipt_path'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);

            if ($status === ExpenseStatus::Approved) {
                $this->syncTransaction($expense, FinancialTransactionStatus::Confirmed, $actor);
            }
            $expense->load(['branch', 'creator']);
            $this->audit->log($actor?->id, 'expenses.create', 'expenses', $expense, null, $this->safe($expense), $request);
            return $expense;
        });
    }

    public function update(Expense $expense, array $data, Request $request): Expense
    {
        return DB::transaction(function () use ($expense, $data, $request) {
            $expense = Expense::query()->lockForUpdate()->findOrFail($expense->id);
            $this->findForActor($expense, $request->user());
            if ($expense->status !== ExpenseStatus::Pending) {
                throw ValidationException::withMessages(['status' => 'Only pending expenses can be updated.']);
            }
            $old = $this->safe($expense);
            $expense->fill(collect($data)->only(['category', 'amount', 'currency_code', 'incurred_at', 'receipt_path', 'notes'])->toArray())->save();
            $expense->load(['branch', 'creator']);
            $this->audit->log($request->user()?->id, 'expenses.update', 'expenses', $expense, $old, $this->safe($expense), $request);
            return $expense;
        });
    }

    public function updateStatus(Expense $expense, string $status, ?string $notes, Request $request): Expense
    {
        return DB::transaction(function () use ($expense, $status, $notes, $request) {
            $expense = Expense::query()->lockForUpdate()->findOrFail($expense->id);
            $this->findForActor($expense, $request->user());
            $to = ExpenseStatus::from($status);
            if (! $expense->status->canTransitionTo($to)) {
                throw ValidationException::withMessages(['status' => "Cannot transition expense from {$expense->status->value} to {$to->value}."]);
            }
            $old = $this->safe($expense);
            $expense->update([
                'status' => $to,
                'notes' => $notes ?? $expense->notes,
                'approved_by' => $to === ExpenseStatus::Approved ? $request->user()->id : $expense->approved_by,
            ]);
            if ($to === ExpenseStatus::Approved) {
                $this->syncTransaction($expense, FinancialTransactionStatus::Confirmed, $request->user());
            } elseif ($to === ExpenseStatus::Voided) {
                $this->syncTransaction($expense, FinancialTransactionStatus::Voided, $request->user());
            }
            $expense->load(['branch', 'creator']);
            $this->audit->log($request->user()?->id, 'expenses.status', 'expenses', $expense, $old, $this->safe($expense), $request);
            return $expense;
        });
    }

    public function delete(Expense $expense, Request $request): void
    {
        DB::transaction(function () use ($expense, $request) {
            $expense = Expense::query()->lockForUpdate()->findOrFail($expense->id);
            $this->findForActor($expense, $request->user());
            if (! in_array($expense->status, [ExpenseStatus::Pending, ExpenseStatus::Voided], true)) {
                throw ValidationException::withMessages(['expense' => 'Only pending or voided expenses can be deleted.']);
            }
            $old = $this->safe($expense);
            $this->syncTransaction($expense, FinancialTransactionStatus::Voided, $request->user());
            $expense->delete();
            $this->audit->log($request->user()?->id, 'expenses.delete', 'expenses', $expense, $old, null, $request);
        });
    }

    private function syncTransaction(Expense $expense, FinancialTransactionStatus $status, ?User $actor): void
    {
        $tx = FinancialTransaction::query()->where('reference_type', $expense->getMorphClass())
            ->where('reference_id', $expense->id)->lockForUpdate()->first();
        $payload = [
            'branch_id' => $expense->branch_id,
            'reference_type' => $expense->getMorphClass(),
            'reference_id' => $expense->id,
            'type' => 'expense.' . $expense->category,
            'direction' => FinancialTransactionDirection::Out,
            'amount' => $expense->amount,
            'currency_code' => $expense->currency_code,
            'status' => $status,
            'reference_no' => null,
            'created_by' => $tx?->created_by ?? $actor?->id,
            'approved_by' => $status === FinancialTransactionStatus::Confirmed ? $actor?->id : $tx?->approved_by,
            'occurred_at' => $expense->incurred_at ?? now(),
            'metadata' => ['expense_id' => $expense->id, 'expense_status' => $expense->status->value],
        ];
        if ($tx) { $tx->update($payload); return; }
        if ($status === FinancialTransactionStatus::Confirmed) {
            FinancialTransaction::query()->create($payload);
        }
    }

    private function safe(Expense $expense): array
    {
        return $expense->only(['id', 'branch_id', 'category', 'amount', 'currency_code', 'status', 'incurred_at', 'created_by', 'approved_by', 'receipt_path', 'notes']);
    }
}
