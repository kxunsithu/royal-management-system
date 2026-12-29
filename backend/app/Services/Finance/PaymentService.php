<?php

namespace App\Services\Finance;

use App\Enums\FinancialTransactionDirection;
use App\Enums\FinancialTransactionStatus;
use App\Enums\PaymentStatus;
use App\Models\BusinessSetting;
use App\Models\Delivery;
use App\Models\FinancialTransaction;
use App\Models\Parcel;
use App\Models\Payment;
use App\Models\User;
use App\Services\Audit\ActivityLogService;
use App\Services\Branch\BranchScopeService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class PaymentService
{
    public function __construct(
        private readonly ActivityLogService $audit,
        private readonly BranchScopeService $scope,
    ) {}

    public function list(array $filters, User $actor): LengthAwarePaginator
    {
        $query = Payment::query()->with(['branch', 'customer', 'parcel']);
        $this->applyScope($query, $actor, 'payments');
        if (! empty($filters['status'])) $query->where('status', $filters['status']);
        if (! empty($filters['type'])) $query->where('type', $filters['type']);
        if (! empty($filters['method'])) $query->where('method', $filters['method']);
        if (! empty($filters['branch_id'])) $query->where('branch_id', $filters['branch_id']);
        if (! empty($filters['parcel_id'])) $query->where('parcel_id', $filters['parcel_id']);
        if (! empty($filters['delivery_id'])) $query->where('delivery_id', $filters['delivery_id']);
        if (! empty($filters['from'])) $query->where('paid_at', '>=', $filters['from']);
        if (! empty($filters['to'])) $query->where('paid_at', '<=', $filters['to']);
        if (! empty($filters['search'])) {
            $s = $filters['search'];
            $query->where(fn ($q) => $q->where('reference', 'like', "%{$s}%")->orWhere('notes', 'like', "%{$s}%"));
        }
        return $query->latest('paid_at')->latest()->paginate(min((int) ($filters['per_page'] ?? 15), 100));
    }

    public function findForActor(Payment $payment, User $actor): Payment
    {
        $scoped = $this->scope->accessibleModuleBranchId($actor, 'payments');
        if ($scoped && (string) $payment->branch_id !== (string) $scoped) {
            throw new AccessDeniedHttpException('Forbidden.');
        }
        return $payment->load(['branch', 'customer', 'parcel']);
    }

    public function create(array $data, Request $request): Payment
    {
        return DB::transaction(function () use ($data, $request) {
            $actor = $request->user();
            $data = $this->normalize($data, $actor, null);
            $status = PaymentStatus::tryFrom($data['status'] ?? PaymentStatus::Pending->value) ?? PaymentStatus::Pending;
            if (! in_array($status, [PaymentStatus::Pending, PaymentStatus::Confirmed], true)) {
                throw ValidationException::withMessages(['status' => 'Payment can only be created as pending or confirmed.']);
            }

            $payment = Payment::query()->create([
                'branch_id' => $data['branch_id'],
                'parcel_id' => $data['parcel_id'] ?? null,
                'delivery_id' => $data['delivery_id'] ?? null,
                'customer_id' => $data['customer_id'] ?? null,
                'type' => $data['type'],
                'method' => $data['method'],
                'amount' => $data['amount'],
                'currency_code' => $data['currency_code'],
                'status' => $status,
                'reference' => $data['reference'] ?? null,
                'paid_at' => $status === PaymentStatus::Confirmed ? ($data['paid_at'] ?? now()) : ($data['paid_at'] ?? null),
                'received_by' => $status === PaymentStatus::Confirmed ? $actor->id : null,
                'approved_by' => null,
                'notes' => $data['notes'] ?? null,
            ]);

            if ($status === PaymentStatus::Confirmed) {
                $this->syncTransaction($payment, FinancialTransactionStatus::Confirmed, $actor);
            }

            $payment->load(['branch', 'customer', 'parcel']);
            $this->audit->log($actor?->id, 'payments.create', 'payments', $payment, null, $this->safe($payment), $request);
            return $payment;
        });
    }

    public function update(Payment $payment, array $data, Request $request): Payment
    {
        return DB::transaction(function () use ($payment, $data, $request) {
            $payment = Payment::query()->lockForUpdate()->findOrFail($payment->id);
            $this->findForActor($payment, $request->user());
            if ($payment->status !== PaymentStatus::Pending) {
                throw ValidationException::withMessages(['status' => 'Only pending payments can be updated.']);
            }
            $data = $this->normalize($data, $request->user(), $payment);
            $old = $this->safe($payment);
            $payment->fill(collect($data)->only([
                'parcel_id', 'delivery_id', 'customer_id', 'type', 'method', 'amount',
                'currency_code', 'reference', 'paid_at', 'notes',
            ])->toArray())->save();
            $payment->load(['branch', 'customer', 'parcel']);
            $this->audit->log($request->user()?->id, 'payments.update', 'payments', $payment, $old, $this->safe($payment), $request);
            return $payment;
        });
    }

    public function updateStatus(Payment $payment, string $status, ?string $notes, Request $request): Payment
    {
        return DB::transaction(function () use ($payment, $status, $notes, $request) {
            $payment = Payment::query()->lockForUpdate()->findOrFail($payment->id);
            $this->findForActor($payment, $request->user());
            $to = PaymentStatus::from($status);
            if (! $payment->status->canTransitionTo($to)) {
                throw ValidationException::withMessages(['status' => "Cannot transition payment from {$payment->status->value} to {$to->value}."]);
            }
            $old = $this->safe($payment);
            $updates = ['status' => $to, 'notes' => $notes ?? $payment->notes];
            if ($to === PaymentStatus::Confirmed) {
                $updates['paid_at'] = $payment->paid_at ?? now();
                $updates['received_by'] = $payment->received_by ?? $request->user()->id;
                $updates['approved_by'] = $request->user()->id;
            }
            if (in_array($to, [PaymentStatus::Voided, PaymentStatus::Refunded], true)) {
                $updates['approved_by'] = $request->user()->id;
            }
            $payment->update($updates);

            if ($to === PaymentStatus::Confirmed) {
                $this->syncTransaction($payment, FinancialTransactionStatus::Confirmed, $request->user());
            } elseif (in_array($to, [PaymentStatus::Voided, PaymentStatus::Refunded], true)) {
                $this->syncTransaction($payment, FinancialTransactionStatus::Voided, $request->user());
            }

            $payment->load(['branch', 'customer', 'parcel']);
            $this->audit->log($request->user()?->id, 'payments.status', 'payments', $payment, $old, $this->safe($payment), $request);
            return $payment;
        });
    }

    public function delete(Payment $payment, Request $request): void
    {
        DB::transaction(function () use ($payment, $request) {
            $payment = Payment::query()->lockForUpdate()->findOrFail($payment->id);
            $this->findForActor($payment, $request->user());
            if (! in_array($payment->status, [PaymentStatus::Pending, PaymentStatus::Voided], true)) {
                throw ValidationException::withMessages(['payment' => 'Only pending or voided payments can be deleted.']);
            }
            $old = $this->safe($payment);
            $this->syncTransaction($payment, FinancialTransactionStatus::Voided, $request->user());
            $payment->delete();
            $this->audit->log($request->user()?->id, 'payments.delete', 'payments', $payment, $old, null, $request);
        });
    }

    private function normalize(array $data, User $actor, ?Payment $payment): array
    {
        $branchId = $data['branch_id'] ?? $payment?->branch_id ?? $actor->branch_id;
        if (! $branchId) {
            throw ValidationException::withMessages(['branch_id' => 'Branch is required.']);
        }
        $scoped = $this->scope->accessibleModuleBranchId($actor, 'payments');
        if ($scoped && (string) $branchId !== (string) $scoped) {
            throw new AccessDeniedHttpException('Forbidden.');
        }
        $data['branch_id'] = $branchId;
        $data['currency_code'] = $data['currency_code']
            ?? $payment?->currency_code
            ?? BusinessSetting::query()->value('currency_code')
            ?? 'MMK';

        if (! empty($data['parcel_id'])) {
            $parcel = Parcel::query()->findOrFail($data['parcel_id']);
            if ($scoped && (string) $parcel->branch_id !== (string) $scoped) {
                throw new AccessDeniedHttpException('Forbidden.');
            }
            $data['customer_id'] = $data['customer_id'] ?? $parcel->receiver_customer_id;
        }
        if (! empty($data['delivery_id'])) {
            $delivery = Delivery::query()->findOrFail($data['delivery_id']);
            if ($scoped && (string) $delivery->branch_id !== (string) $scoped) {
                throw new AccessDeniedHttpException('Forbidden.');
            }
            if (! empty($data['parcel_id']) && (string) $delivery->parcel_id !== (string) $data['parcel_id']) {
                throw ValidationException::withMessages(['delivery_id' => 'Delivery does not belong to the selected parcel.']);
            }
            $data['parcel_id'] = $data['parcel_id'] ?? $delivery->parcel_id;
            $data['branch_id'] = $data['branch_id'] ?: $delivery->branch_id;
        }
        return $data;
    }

    private function syncTransaction(Payment $payment, FinancialTransactionStatus $status, ?User $actor): void
    {
        $tx = FinancialTransaction::query()->where('reference_type', $payment->getMorphClass())
            ->where('reference_id', $payment->id)->lockForUpdate()->first();

        $payload = [
            'branch_id' => $payment->branch_id,
            'reference_type' => $payment->getMorphClass(),
            'reference_id' => $payment->id,
            'type' => 'payment.' . ($payment->type?->value ?? $payment->type),
            'direction' => FinancialTransactionDirection::In,
            'amount' => $payment->amount,
            'currency_code' => $payment->currency_code,
            'status' => $status,
            'reference_no' => $payment->reference,
            'created_by' => $tx?->created_by ?? $actor?->id,
            'approved_by' => $status === FinancialTransactionStatus::Confirmed ? $actor?->id : $tx?->approved_by,
            'occurred_at' => $payment->paid_at ?? now(),
            'metadata' => ['payment_id' => $payment->id, 'payment_status' => $payment->status->value],
        ];

        if ($tx) {
            $tx->update($payload);
            return;
        }
        if ($status === FinancialTransactionStatus::Confirmed) {
            FinancialTransaction::query()->create($payload);
        }
    }

    private function applyScope($query, User $actor, string $module): void
    {
        $scoped = $this->scope->accessibleModuleBranchId($actor, $module);
        if ($scoped) {
            $query->where('branch_id', $scoped);
        }
    }

    private function safe(Payment $payment): array
    {
        return $payment->only([
            'id', 'branch_id', 'parcel_id', 'delivery_id', 'customer_id', 'type', 'method',
            'amount', 'currency_code', 'status', 'reference', 'paid_at', 'received_by', 'approved_by', 'notes',
        ]);
    }
}
