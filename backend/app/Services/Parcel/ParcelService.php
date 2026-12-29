<?php

namespace App\Services\Parcel;

use App\Enums\ParcelStatus;
use App\Models\BusinessSetting;
use App\Models\Parcel;
use App\Models\ParcelStatusHistory;
use App\Models\User;
use App\Services\Audit\ActivityLogService;
use App\Services\Branch\BranchScopeService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class ParcelService
{
    public function __construct(
        private readonly ActivityLogService $audit,
        private readonly BranchScopeService $scope,
    ) {}

    public function list(array $filters, User $actor): LengthAwarePaginator
    {
        $query = Parcel::query()->with(['branch', 'sender', 'receiver']);
        $scopedBranchId = $this->scope->accessibleModuleBranchId($actor, 'parcels');
        if ($scopedBranchId) {
            $query->where('branch_id', $scopedBranchId);
        }

        if (! empty($filters['search'])) {
            $s = $filters['search'];
            $query->where(function ($q) use ($s) {
                $q->where('tracking_number', 'like', "%{$s}%")
                    ->orWhere('description', 'like', "%{$s}%")
                    ->orWhereHas('sender', fn ($c) => $c->where('name', 'like', "%{$s}%")->orWhere('phone', 'like', "%{$s}%"))
                    ->orWhereHas('receiver', fn ($c) => $c->where('name', 'like', "%{$s}%")->orWhere('phone', 'like', "%{$s}%"));
            });
        }
        if (! empty($filters['status'])) $query->where('status', $filters['status']);
        if (! empty($filters['branch_id']) && ! $scopedBranchId) $query->where('branch_id', $filters['branch_id']);
        if (! empty($filters['sender_customer_id'])) $query->where('sender_customer_id', $filters['sender_customer_id']);
        if (! empty($filters['receiver_customer_id'])) $query->where('receiver_customer_id', $filters['receiver_customer_id']);

        return $query->latest()->paginate(min((int) ($filters['per_page'] ?? 15), 100));
    }

    public function findForActor(Parcel $parcel, User $actor): Parcel
    {
        $scopedBranchId = $this->scope->accessibleModuleBranchId($actor, 'parcels');
        if ($scopedBranchId && $parcel->branch_id !== $scopedBranchId) {
            throw new AccessDeniedHttpException('Forbidden.');
        }
        return $parcel->load(['branch', 'sender', 'receiver', 'senderAddress', 'receiverAddress', 'statusHistories']);
    }

    public function create(array $data, Request $request): Parcel
    {
        return DB::transaction(function () use ($data, $request) {
            $actor = $request->user();
            $scopedBranchId = $this->scope->accessibleModuleBranchId($actor, 'parcels');
            if ($scopedBranchId && ! empty($data['branch_id']) && $data['branch_id'] !== $scopedBranchId) {
                throw new AccessDeniedHttpException('Forbidden.');
            }
            $branchId = $scopedBranchId ?? $data['branch_id'] ?? $actor->branch_id;
            if (! $branchId) {
                throw ValidationException::withMessages(['branch_id' => 'The branch_id field is required.']);
            }

            $this->validateAddressOwnership($data);

            $currency = $data['currency_code'] ?? BusinessSetting::query()->first()?->currency_code;
            $parcel = Parcel::query()->create([
                'tracking_number' => $data['tracking_number'],
                'branch_id' => $branchId,
                'sender_customer_id' => $data['sender_customer_id'],
                'sender_address_id' => $data['sender_address_id'] ?? null,
                'receiver_customer_id' => $data['receiver_customer_id'],
                'receiver_address_id' => $data['receiver_address_id'] ?? null,
                'description' => $data['description'] ?? null,
                'weight_kg' => $data['weight_kg'] ?? null,
                'length_cm' => $data['length_cm'] ?? null,
                'width_cm' => $data['width_cm'] ?? null,
                'height_cm' => $data['height_cm'] ?? null,
                'declared_value' => $data['declared_value'] ?? null,
                'delivery_fee' => $data['delivery_fee'] ?? 0,
                'cod_amount' => $data['cod_amount'] ?? 0,
                'currency_code' => $currency,
                'status' => ParcelStatus::Pending,
                'remarks' => $data['remarks'] ?? null,
                'created_by' => $actor?->id,
            ]);

            $parcel->statusHistories()->create([
                'from_status' => null,
                'to_status' => ParcelStatus::Pending->value,
                'note' => 'Parcel created.',
                'changed_by' => $actor?->id,
                'changed_at' => now(),
            ]);

            $parcel->load(['branch', 'sender', 'receiver', 'senderAddress', 'receiverAddress', 'statusHistories']);
            $this->audit->log($actor?->id, 'parcels.create', 'parcels', $parcel, null, $this->safe($parcel), $request);
            return $parcel;
        });
    }

    public function update(Parcel $parcel, array $data, Request $request): Parcel
    {
        return DB::transaction(function () use ($parcel, $data, $request) {
            $this->findForActor($parcel, $request->user());
            $old = $this->safe($parcel);

            $effective = [
                'sender_customer_id' => $data['sender_customer_id'] ?? $parcel->sender_customer_id,
                'sender_address_id' => array_key_exists('sender_address_id', $data) ? $data['sender_address_id'] : $parcel->sender_address_id,
                'receiver_customer_id' => $data['receiver_customer_id'] ?? $parcel->receiver_customer_id,
                'receiver_address_id' => array_key_exists('receiver_address_id', $data) ? $data['receiver_address_id'] : $parcel->receiver_address_id,
            ];
            $this->validateAddressOwnership($effective);

            $parcel->fill(collect($data)->only([
                'tracking_number', 'sender_customer_id', 'sender_address_id',
                'receiver_customer_id', 'receiver_address_id', 'description',
                'weight_kg', 'length_cm', 'width_cm', 'height_cm', 'declared_value',
                'delivery_fee', 'cod_amount', 'currency_code', 'remarks',
            ])->toArray())->save();

            $parcel->load(['branch', 'sender', 'receiver', 'senderAddress', 'receiverAddress', 'statusHistories']);
            $this->audit->log($request->user()?->id, 'parcels.update', 'parcels', $parcel, $old, $this->safe($parcel), $request);
            return $parcel;
        });
    }

    public function changeStatus(Parcel $parcel, string $status, ?string $note, ?array $metadata, Request $request): Parcel
    {
        return DB::transaction(function () use ($parcel, $status, $note, $metadata, $request) {
            $this->findForActor($parcel, $request->user());
            $from = $parcel->status;
            $to = ParcelStatus::tryFrom($status);

            if (! $to || ! $from->canTransitionTo($to)) {
                throw ValidationException::withMessages([
                    'status' => "Cannot transition parcel from {$from->value} to {$status}.",
                ]);
            }

            $old = $this->safe($parcel);
            $parcel->update(['status' => $to]);
            $parcel->statusHistories()->create([
                'from_status' => $from->value,
                'to_status' => $to->value,
                'note' => $note,
                'changed_by' => $request->user()?->id,
                'changed_at' => now(),
                'metadata' => $metadata,
            ]);

            $parcel->load(['branch', 'sender', 'receiver', 'senderAddress', 'receiverAddress', 'statusHistories']);
            $this->audit->log($request->user()?->id, 'parcels.status_change', 'parcels', $parcel, $old, $this->safe($parcel), $request);
            return $parcel;
        });
    }

    public function statusHistories(Parcel $parcel, User $actor, array $filters = []): LengthAwarePaginator
    {
        $this->findForActor($parcel, $actor);
        return $parcel->statusHistories()->latest('changed_at')->paginate(min((int) ($filters['per_page'] ?? 15), 100));
    }

    public function delete(Parcel $parcel, Request $request): void
    {
        DB::transaction(function () use ($parcel, $request) {
            $this->findForActor($parcel, $request->user());
            if (! in_array($parcel->status, [ParcelStatus::Pending, ParcelStatus::Cancelled], true)) {
                throw ValidationException::withMessages(['parcel' => 'Only pending or cancelled parcels can be deleted.']);
            }
            $old = $this->safe($parcel);
            $parcel->delete();
            $this->audit->log($request->user()?->id, 'parcels.delete', 'parcels', $parcel, $old, null, $request);
        });
    }

    private function validateAddressOwnership(array $data): void
    {
        if (! empty($data['sender_address_id'])) {
            $address = \App\Models\CustomerAddress::query()->find($data['sender_address_id']);
            if (! $address || $address->customer_id !== ($data['sender_customer_id'] ?? null)) {
                throw ValidationException::withMessages(['sender_address_id' => 'The selected sender address does not belong to the sender customer.']);
            }
        }
        if (! empty($data['receiver_address_id'])) {
            $address = \App\Models\CustomerAddress::query()->find($data['receiver_address_id']);
            if (! $address || $address->customer_id !== ($data['receiver_customer_id'] ?? null)) {
                throw ValidationException::withMessages(['receiver_address_id' => 'The selected receiver address does not belong to the receiver customer.']);
            }
        }
    }

    private function safe(Parcel $parcel): array
    {
        return $parcel->only([
            'id', 'tracking_number', 'branch_id', 'sender_customer_id', 'sender_address_id',
            'receiver_customer_id', 'receiver_address_id', 'description', 'weight_kg',
            'length_cm', 'width_cm', 'height_cm', 'declared_value', 'delivery_fee',
            'cod_amount', 'currency_code', 'status', 'remarks', 'created_by',
        ]);
    }
}
