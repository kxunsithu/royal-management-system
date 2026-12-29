<?php

namespace App\Services\Delivery;

use App\Enums\DeliveryStatus;
use App\Enums\ParcelStatus;
use App\Models\CustomerAddress;
use App\Models\Delivery;
use App\Models\DeliveryAssignment;
use App\Models\Parcel;
use App\Models\ParcelStatusHistory;
use App\Models\User;
use App\Services\Audit\ActivityLogService;
use App\Services\Auth\PermissionService;
use App\Services\Duty\DutySessionService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class DeliveryService
{
    public function __construct(
        private readonly ActivityLogService $audit,
        private readonly PermissionService $permissions,
        private readonly DutySessionService $duty,
    ) {}

    public function list(array $filters, User $actor): LengthAwarePaginator
    {
        $query = Delivery::query()->with(['parcel', 'branch', 'assignedTo']);
        $this->applyScope($query, $actor);

        if (! empty($filters['search'])) {
            $s = $filters['search'];
            $query->where(function ($q) use ($s) {
                $q->where('recipient_name', 'like', "%{$s}%")
                    ->orWhere('recipient_phone', 'like', "%{$s}%")
                    ->orWhereHas('parcel', fn ($p) => $p->where('tracking_number', 'like', "%{$s}%"));
            });
        }
        if (! empty($filters['status'])) $query->where('status', $filters['status']);
        if (! empty($filters['parcel_id'])) $query->where('parcel_id', $filters['parcel_id']);
        if (! empty($filters['branch_id']) && $this->canViewAllOrBranch($actor)) {
            $query->where('branch_id', $filters['branch_id']);
        }
        if (! empty($filters['assigned_to']) && $this->canViewAllOrBranch($actor)) {
            $query->where('assigned_to', $filters['assigned_to']);
        }
        return $query->latest()->paginate(min((int) ($filters['per_page'] ?? 15), 100));
    }

    public function findForActor(Delivery $delivery, User $actor): Delivery
    {
        if (! $this->isAccessible($delivery, $actor)) {
            throw new AccessDeniedHttpException('Forbidden.');
        }
        return $delivery->load(['parcel', 'branch', 'assignedTo', 'deliveryAddress', 'assignments.assignee']);
    }

    public function create(array $data, Request $request): Delivery
    {
        return DB::transaction(function () use ($data, $request) {
            $actor = $request->user();
            $parcel = Parcel::query()->lockForUpdate()->findOrFail($data['parcel_id']);
            if ($parcel->status !== ParcelStatus::Processing) {
                throw ValidationException::withMessages(['parcel_id' => 'Parcel must be in processing status to create a delivery.']);
            }
            $activeDelivery = Delivery::query()->where('parcel_id', $parcel->id)
                ->whereIn('status', [
                    DeliveryStatus::Pending->value,
                    DeliveryStatus::Assigned->value,
                    DeliveryStatus::InProgress->value,
                    DeliveryStatus::Failed->value,
                ])->exists();
            if ($activeDelivery) {
                throw ValidationException::withMessages(['parcel_id' => 'Parcel already has an active delivery.']);
            }

            $branchId = $data['branch_id'] ?? $parcel->branch_id;
            if ($this->isBranchScoped($actor) && $branchId !== $actor->branch_id) {
                throw new AccessDeniedHttpException('Forbidden.');
            }
            if (! $this->canViewAllOrBranch($actor) && $actor->branch_id && $branchId !== $actor->branch_id) {
                throw new AccessDeniedHttpException('Forbidden.');
            }

            $addressId = $data['delivery_address_id'] ?? $parcel->receiver_address_id;
            if ($addressId) {
                $address = CustomerAddress::query()->findOrFail($addressId);
                if ($address->customer_id !== $parcel->receiver_customer_id) {
                    throw ValidationException::withMessages(['delivery_address_id' => 'Delivery address must belong to the receiver customer.']);
                }
            }

            $delivery = Delivery::query()->create([
                'parcel_id' => $parcel->id,
                'branch_id' => $branchId,
                'delivery_address_id' => $addressId,
                'recipient_name' => $data['recipient_name'] ?? $parcel->receiver?->name,
                'recipient_phone' => $data['recipient_phone'] ?? $parcel->receiver?->phone,
                'status' => DeliveryStatus::Pending,
                'delivery_fee' => $data['delivery_fee'] ?? $parcel->delivery_fee,
                'cod_amount' => $data['cod_amount'] ?? $parcel->cod_amount,
                'currency_code' => $data['currency_code'] ?? $parcel->currency_code,
                'scheduled_at' => $data['scheduled_at'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);
            $delivery->load(['parcel', 'branch', 'assignedTo', 'deliveryAddress', 'assignments.assignee']);
            $this->audit->log($actor?->id, 'deliveries.create', 'deliveries', $delivery, null, $this->safe($delivery), $request);
            return $delivery;
        });
    }

    public function update(Delivery $delivery, array $data, Request $request): Delivery
    {
        return DB::transaction(function () use ($delivery, $data, $request) {
            $delivery = Delivery::query()->lockForUpdate()->findOrFail($delivery->id);
            $this->findForActor($delivery, $request->user());
            if (in_array($delivery->status, [DeliveryStatus::Delivered, DeliveryStatus::Cancelled, DeliveryStatus::Returned], true)) {
                throw ValidationException::withMessages(['delivery' => 'Completed, returned or cancelled deliveries cannot be updated.']);
            }
            if (! empty($data['delivery_address_id'])) {
                $address = CustomerAddress::query()->findOrFail($data['delivery_address_id']);
                if ($address->customer_id !== $delivery->parcel->receiver_customer_id) {
                    throw ValidationException::withMessages(['delivery_address_id' => 'Delivery address must belong to the receiver customer.']);
                }
            }
            $old = $this->safe($delivery);
            $delivery->fill(collect($data)->only([
                'delivery_address_id', 'recipient_name', 'recipient_phone',
                'delivery_fee', 'cod_amount', 'currency_code', 'scheduled_at', 'notes',
            ])->toArray())->save();
            $delivery->load(['parcel', 'branch', 'assignedTo', 'deliveryAddress', 'assignments.assignee']);
            $this->audit->log($request->user()?->id, 'deliveries.update', 'deliveries', $delivery, $old, $this->safe($delivery), $request);
            return $delivery;
        });
    }

    public function assign(Delivery $delivery, string $assigneeId, ?string $reason, Request $request): Delivery
    {
        return DB::transaction(function () use ($delivery, $assigneeId, $reason, $request) {
            $delivery = Delivery::query()->lockForUpdate()->findOrFail($delivery->id);
            $this->findForActor($delivery, $request->user());
            if (! in_array($delivery->status, [DeliveryStatus::Pending, DeliveryStatus::Assigned], true)) {
                throw ValidationException::withMessages(['status' => 'Only pending or assigned deliveries can be assigned.']);
            }
            $assignee = User::query()->findOrFail($assigneeId);
            if ($assignee->status !== 'active') {
                throw ValidationException::withMessages(['assigned_to' => 'Assignee must be an active user.']);
            }
            if ($this->isBranchScoped($request->user()) && $assignee->branch_id !== $request->user()->branch_id) {
                throw new AccessDeniedHttpException('Forbidden.');
            }
            if ($assignee->branch_id && $assignee->branch_id !== $delivery->branch_id) {
                throw ValidationException::withMessages(['assigned_to' => 'Assignee must belong to the delivery branch.']);
            }

            $this->closeActiveAssignment($delivery, $reason);
            DeliveryAssignment::query()->create([
                'delivery_id' => $delivery->id,
                'assigned_to' => $assignee->id,
                'assigned_by' => $request->user()->id,
                'assigned_at' => now(),
                'reason' => $reason,
            ]);

            $old = $this->safe($delivery);
            $delivery->update([
                'assigned_to' => $assignee->id,
                'assigned_by' => $request->user()->id,
                'status' => DeliveryStatus::Assigned,
            ]);
            $delivery->load(['parcel', 'branch', 'assignedTo', 'deliveryAddress', 'assignments.assignee']);
            $this->audit->log($request->user()?->id, 'deliveries.assign', 'deliveries', $delivery, $old, $this->safe($delivery), $request);
            return $delivery;
        });
    }

    public function unassign(Delivery $delivery, ?string $reason, Request $request): Delivery
    {
        return DB::transaction(function () use ($delivery, $reason, $request) {
            $delivery = Delivery::query()->lockForUpdate()->findOrFail($delivery->id);
            $this->findForActor($delivery, $request->user());
            if ($delivery->status !== DeliveryStatus::Assigned) {
                throw ValidationException::withMessages(['status' => 'Only assigned deliveries can be unassigned.']);
            }
            $old = $this->safe($delivery);
            $this->closeActiveAssignment($delivery, $reason);
            $delivery->update(['assigned_to' => null, 'assigned_by' => null, 'status' => DeliveryStatus::Pending]);
            $delivery->load(['parcel', 'branch', 'assignedTo', 'deliveryAddress', 'assignments.assignee']);
            $this->audit->log($request->user()?->id, 'deliveries.unassign', 'deliveries', $delivery, $old, $this->safe($delivery), $request);
            return $delivery;
        });
    }

    public function start(Delivery $delivery, Request $request): Delivery
    {
        return DB::transaction(function () use ($delivery, $request) {
            $delivery = Delivery::query()->lockForUpdate()->findOrFail($delivery->id);
            $this->findForActor($delivery, $request->user());
            if ($delivery->status !== DeliveryStatus::Assigned || ! $delivery->assigned_to) {
                throw ValidationException::withMessages(['status' => 'Delivery must be assigned before starting.']);
            }
            $assignee = User::query()->findOrFail($delivery->assigned_to);
            if (! $this->duty->hasActiveDuty($assignee)) {
                throw ValidationException::withMessages(['duty' => 'Assignee must have an active duty session to start delivery.']);
            }

            $parcel = Parcel::query()->lockForUpdate()->findOrFail($delivery->parcel_id);
            $this->transitionParcel($parcel, ParcelStatus::OutForDelivery, 'Out for delivery on ' . $delivery->id, $request->user());

            $old = $this->safe($delivery);
            $delivery->update(['status' => DeliveryStatus::InProgress, 'started_at' => now()]);
            $delivery->load(['parcel', 'branch', 'assignedTo', 'deliveryAddress', 'assignments.assignee']);
            $this->audit->log($request->user()?->id, 'deliveries.start', 'deliveries', $delivery, $old, $this->safe($delivery), $request);
            return $delivery;
        });
    }

    public function complete(Delivery $delivery, array $data, Request $request): Delivery
    {
        return DB::transaction(function () use ($delivery, $data, $request) {
            $delivery = Delivery::query()->lockForUpdate()->findOrFail($delivery->id);
            $this->findForActor($delivery, $request->user());
            if ($delivery->status !== DeliveryStatus::InProgress) {
                throw ValidationException::withMessages(['status' => 'Only in-progress deliveries can be completed.']);
            }
            $parcel = Parcel::query()->lockForUpdate()->findOrFail($delivery->parcel_id);
            $this->transitionParcel($parcel, ParcelStatus::Delivered, 'Delivered successfully', $request->user());

            $old = $this->safe($delivery);
            $delivery->update([
                'status' => DeliveryStatus::Delivered,
                'completed_at' => now(),
                'proof_photo_path' => $data['proof_photo_path'] ?? null,
                'notes' => $data['notes'] ?? $delivery->notes,
            ]);
            $delivery->load(['parcel', 'branch', 'assignedTo', 'deliveryAddress', 'assignments.assignee']);
            $this->audit->log($request->user()?->id, 'deliveries.complete', 'deliveries', $delivery, $old, $this->safe($delivery), $request);
            return $delivery;
        });
    }

    public function fail(Delivery $delivery, string $failureReason, ?string $notes, Request $request): Delivery
    {
        return DB::transaction(function () use ($delivery, $failureReason, $notes, $request) {
            $delivery = Delivery::query()->lockForUpdate()->findOrFail($delivery->id);
            $this->findForActor($delivery, $request->user());
            if (! in_array($delivery->status, [DeliveryStatus::Assigned, DeliveryStatus::InProgress], true)) {
                throw ValidationException::withMessages(['status' => 'Only assigned or in-progress deliveries can be marked as failed.']);
            }
            $parcel = Parcel::query()->lockForUpdate()->findOrFail($delivery->parcel_id);
            if ($parcel->status === ParcelStatus::OutForDelivery) {
                $this->transitionParcel($parcel, ParcelStatus::Failed, 'Delivery failed: ' . $failureReason, $request->user());
            }

            $old = $this->safe($delivery);
            $delivery->update([
                'status' => DeliveryStatus::Failed,
                'failed_at' => now(),
                'failure_reason' => $failureReason,
                'notes' => $notes ?? $delivery->notes,
            ]);
            $delivery->load(['parcel', 'branch', 'assignedTo', 'deliveryAddress', 'assignments.assignee']);
            $this->audit->log($request->user()?->id, 'deliveries.fail', 'deliveries', $delivery, $old, $this->safe($delivery), $request);
            return $delivery;
        });
    }

    public function returnToBranch(Delivery $delivery, ?string $notes, Request $request): Delivery
    {
        return DB::transaction(function () use ($delivery, $notes, $request) {
            $delivery = Delivery::query()->lockForUpdate()->findOrFail($delivery->id);
            $this->findForActor($delivery, $request->user());
            if (! in_array($delivery->status, [DeliveryStatus::InProgress, DeliveryStatus::Failed], true)) {
                throw ValidationException::withMessages(['status' => 'Only in-progress or failed deliveries can be returned.']);
            }
            $parcel = Parcel::query()->lockForUpdate()->findOrFail($delivery->parcel_id);
            if (in_array($parcel->status, [ParcelStatus::OutForDelivery, ParcelStatus::Failed], true)) {
                $this->transitionParcel($parcel, ParcelStatus::Returned, 'Delivery returned to branch', $request->user());
            }

            $old = $this->safe($delivery);
            $delivery->update(['status' => DeliveryStatus::Returned, 'notes' => $notes ?? $delivery->notes]);
            $delivery->load(['parcel', 'branch', 'assignedTo', 'deliveryAddress', 'assignments.assignee']);
            $this->audit->log($request->user()?->id, 'deliveries.return', 'deliveries', $delivery, $old, $this->safe($delivery), $request);
            return $delivery;
        });
    }

    public function cancel(Delivery $delivery, ?string $reason, Request $request): Delivery
    {
        return DB::transaction(function () use ($delivery, $reason, $request) {
            $delivery = Delivery::query()->lockForUpdate()->findOrFail($delivery->id);
            $this->findForActor($delivery, $request->user());
            if (! $delivery->status->canTransitionTo(DeliveryStatus::Cancelled)) {
                throw ValidationException::withMessages(['status' => 'Delivery cannot be cancelled from current status.']);
            }
            $parcel = Parcel::query()->lockForUpdate()->findOrFail($delivery->parcel_id);
            if ($parcel->status === ParcelStatus::OutForDelivery) {
                $this->transitionParcel($parcel, ParcelStatus::Processing, 'Delivery cancelled', $request->user());
            }

            $old = $this->safe($delivery);
            $this->closeActiveAssignment($delivery, $reason);
            $delivery->update(['status' => DeliveryStatus::Cancelled, 'notes' => $reason ?? $delivery->notes]);
            $delivery->load(['parcel', 'branch', 'assignedTo', 'deliveryAddress', 'assignments.assignee']);
            $this->audit->log($request->user()?->id, 'deliveries.cancel', 'deliveries', $delivery, $old, $this->safe($delivery), $request);
            return $delivery;
        });
    }

    public function assignments(Delivery $delivery, User $actor, array $filters = []): LengthAwarePaginator
    {
        $delivery = $this->findForActor($delivery, $actor);
        return $delivery->assignments()->with('assignee')->latest('assigned_at')
            ->paginate(min((int) ($filters['per_page'] ?? 15), 100));
    }

    public function delete(Delivery $delivery, Request $request): void
    {
        DB::transaction(function () use ($delivery, $request) {
            $delivery = Delivery::query()->lockForUpdate()->findOrFail($delivery->id);
            $this->findForActor($delivery, $request->user());
            if (! in_array($delivery->status, [DeliveryStatus::Pending, DeliveryStatus::Cancelled], true)) {
                throw ValidationException::withMessages(['delivery' => 'Only pending or cancelled deliveries can be deleted.']);
            }
            $old = $this->safe($delivery);
            $this->closeActiveAssignment($delivery, 'Delivery deleted');
            $delivery->delete();
            $this->audit->log($request->user()?->id, 'deliveries.delete', 'deliveries', $delivery, $old, null, $request);
        });
    }

    private function closeActiveAssignment(Delivery $delivery, ?string $reason): void
    {
        $delivery->assignments()->whereNull('unassigned_at')->update([
            'unassigned_at' => now(),
            'reason' => $reason,
        ]);
    }

    private function transitionParcel(Parcel $parcel, ParcelStatus $to, string $note, ?User $actor): void
    {
        $from = $parcel->status;
        if (! $from->canTransitionTo($to)) {
            throw ValidationException::withMessages(['parcel' => "Cannot transition parcel {$parcel->tracking_number} from {$from->value} to {$to->value}."]);
        }
        $parcel->update(['status' => $to]);
        ParcelStatusHistory::query()->create([
            'parcel_id' => $parcel->id,
            'from_status' => $from->value,
            'to_status' => $to->value,
            'note' => $note,
            'changed_by' => $actor?->id,
            'changed_at' => now(),
        ]);
    }

    private function canViewAllOrBranch(User $actor): bool
    {
        return $this->permissions->userHasPermission($actor, 'deliveries.view_all')
            || $this->permissions->userHasPermission($actor, 'deliveries.view_branch');
    }

    private function isBranchScoped(User $actor): bool
    {
        return ! $this->permissions->userHasPermission($actor, 'deliveries.view_all')
            && $this->permissions->userHasPermission($actor, 'deliveries.view_branch');
    }

    private function applyScope($query, User $actor): void
    {
        if ($this->permissions->userHasPermission($actor, 'deliveries.view_all')) return;
        if ($this->permissions->userHasPermission($actor, 'deliveries.view_branch')) {
            $query->where('branch_id', $actor->branch_id);
            return;
        }
        $query->where('assigned_to', $actor->id);
    }

    private function isAccessible(Delivery $delivery, User $actor): bool
    {
        if ($this->permissions->userHasPermission($actor, 'deliveries.view_all')) return true;
        if ($this->permissions->userHasPermission($actor, 'deliveries.view_branch')) {
            return $delivery->branch_id === $actor->branch_id;
        }
        return $delivery->assigned_to === $actor->id;
    }

    private function safe(Delivery $delivery): array
    {
        return $delivery->only([
            'id', 'parcel_id', 'branch_id', 'assigned_by', 'assigned_to', 'delivery_address_id',
            'recipient_name', 'recipient_phone', 'status', 'delivery_fee', 'cod_amount',
            'currency_code', 'scheduled_at', 'started_at', 'completed_at', 'failed_at',
            'failure_reason', 'proof_photo_path', 'notes',
        ]);
    }
}
