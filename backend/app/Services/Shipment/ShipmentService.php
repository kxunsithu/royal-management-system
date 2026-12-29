<?php

namespace App\Services\Shipment;

use App\Enums\ParcelStatus;
use App\Enums\ShipmentParcelStatus;
use App\Enums\ShipmentStatus;
use App\Models\Parcel;
use App\Models\ParcelStatusHistory;
use App\Models\Shipment;
use App\Models\ShipmentParcel;
use App\Models\User;
use App\Services\Audit\ActivityLogService;
use App\Services\Branch\BranchScopeService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class ShipmentService
{
    public function __construct(
        private readonly ActivityLogService $audit,
        private readonly BranchScopeService $scope,
    ) {}

    public function list(array $filters, User $actor): LengthAwarePaginator
    {
        $query = Shipment::query()->with(['originBranch', 'destinationBranch', 'responsibleUser']);
        $scopedBranchId = $this->scope->accessibleModuleBranchId($actor, 'shipments');
        if ($scopedBranchId) {
            $query->where(function ($q) use ($scopedBranchId) {
                $q->where('origin_branch_id', $scopedBranchId)
                    ->orWhere('destination_branch_id', $scopedBranchId);
            });
        }

        if (! empty($filters['search'])) {
            $s = $filters['search'];
            $query->where(function ($q) use ($s) {
                $q->where('shipment_number', 'like', "%{$s}%")
                    ->orWhereHas('originBranch', fn ($b) => $b->where('name', 'like', "%{$s}%")->orWhere('code', 'like', "%{$s}%"))
                    ->orWhereHas('destinationBranch', fn ($b) => $b->where('name', 'like', "%{$s}%")->orWhere('code', 'like', "%{$s}%"));
            });
        }
        if (! empty($filters['status'])) $query->where('status', $filters['status']);
        if (! empty($filters['origin_branch_id'])) $query->where('origin_branch_id', $filters['origin_branch_id']);
        if (! empty($filters['destination_branch_id'])) $query->where('destination_branch_id', $filters['destination_branch_id']);

        return $query->latest()->paginate(min((int) ($filters['per_page'] ?? 15), 100));
    }

    public function findForActor(Shipment $shipment, User $actor): Shipment
    {
        $scopedBranchId = $this->scope->accessibleModuleBranchId($actor, 'shipments');
        if ($scopedBranchId
            && $shipment->origin_branch_id !== $scopedBranchId
            && $shipment->destination_branch_id !== $scopedBranchId) {
            throw new AccessDeniedHttpException('Forbidden.');
        }
        return $shipment->load(['originBranch', 'destinationBranch', 'responsibleUser', 'shipmentParcels.parcel']);
    }

    public function create(array $data, Request $request): Shipment
    {
        return DB::transaction(function () use ($data, $request) {
            $actor = $request->user();
            $scopedBranchId = $this->scope->accessibleModuleBranchId($actor, 'shipments');
            if ($scopedBranchId && $data['origin_branch_id'] !== $scopedBranchId) {
                throw new AccessDeniedHttpException('Forbidden.');
            }

            $shipment = Shipment::query()->create([
                'shipment_number' => $data['shipment_number'],
                'origin_branch_id' => $data['origin_branch_id'],
                'destination_branch_id' => $data['destination_branch_id'],
                'responsible_user_id' => $data['responsible_user_id'] ?? null,
                'notes' => $data['notes'] ?? null,
                'status' => ShipmentStatus::Draft,
                'created_by' => $actor?->id,
            ]);
            $shipment->load(['originBranch', 'destinationBranch', 'responsibleUser', 'shipmentParcels.parcel']);
            $this->audit->log($actor?->id, 'shipments.create', 'shipments', $shipment, null, $this->safe($shipment), $request);
            return $shipment;
        });
    }

    public function update(Shipment $shipment, array $data, Request $request): Shipment
    {
        return DB::transaction(function () use ($shipment, $data, $request) {
            $shipment = $this->lockShipment($shipment);
            $this->assertOriginBranch($shipment, $request->user());
            if (in_array($shipment->status, [ShipmentStatus::Received, ShipmentStatus::Cancelled], true)) {
                throw ValidationException::withMessages(['shipment' => 'Completed or cancelled shipments cannot be updated.']);
            }
            $old = $this->safe($shipment);
            $shipment->fill(collect($data)->only(['responsible_user_id', 'notes'])->toArray())->save();
            $shipment->load(['originBranch', 'destinationBranch', 'responsibleUser', 'shipmentParcels.parcel']);
            $this->audit->log($request->user()?->id, 'shipments.update', 'shipments', $shipment, $old, $this->safe($shipment), $request);
            return $shipment;
        });
    }

    public function addParcels(Shipment $shipment, array $parcelIds, Request $request): Shipment
    {
        return DB::transaction(function () use ($shipment, $parcelIds, $request) {
            $shipment = $this->lockShipment($shipment);
            $this->assertOriginBranch($shipment, $request->user());
            if ($shipment->status !== ShipmentStatus::Draft) {
                throw ValidationException::withMessages(['shipment' => 'Parcels can only be added to a draft shipment.']);
            }

            $parcels = Parcel::query()->whereIn('id', $parcelIds)->lockForUpdate()->get();
            if ($parcels->count() !== count($parcelIds)) {
                throw ValidationException::withMessages(['parcel_ids' => 'One or more parcels were not found.']);
            }

            foreach ($parcels as $parcel) {
                if ($parcel->branch_id !== $shipment->origin_branch_id) {
                    throw ValidationException::withMessages(['parcel_ids' => "Parcel {$parcel->tracking_number} does not belong to the origin branch."]);
                }
                if ($parcel->status !== ParcelStatus::Processing) {
                    throw ValidationException::withMessages(['parcel_ids' => "Parcel {$parcel->tracking_number} must be in processing status to be loaded."]);
                }
                $alreadyAssigned = ShipmentParcel::query()
                    ->where('parcel_id', $parcel->id)
                    ->whereHas('shipment', fn ($q) => $q->whereIn('status', [
                        ShipmentStatus::Draft->value,
                        ShipmentStatus::InTransit->value,
                        ShipmentStatus::Arrived->value,
                    ]))
                    ->exists();
                if ($alreadyAssigned) {
                    throw ValidationException::withMessages(['parcel_ids' => "Parcel {$parcel->tracking_number} is already assigned to another active shipment."]);
                }
            }

            foreach ($parcels as $parcel) {
                ShipmentParcel::query()->create([
                    'shipment_id' => $shipment->id,
                    'parcel_id' => $parcel->id,
                    'status' => ShipmentParcelStatus::Loaded,
                    'loaded_at' => now(),
                ]);
            }

            $shipment->load(['originBranch', 'destinationBranch', 'responsibleUser', 'shipmentParcels.parcel']);
            $this->audit->log($request->user()?->id, 'shipments.parcels_add', 'shipments', $shipment, null, ['parcel_ids' => $parcelIds], $request);
            return $shipment;
        });
    }

    public function listParcels(Shipment $shipment, User $actor, array $filters = []): LengthAwarePaginator
    {
        $shipment = $this->findForActor($shipment, $actor);
        $paginator = $shipment->shipmentParcels()->with('parcel')->latest()->paginate(min((int) ($filters['per_page'] ?? 15), 100));
        return $paginator;
    }

    public function removeParcel(Shipment $shipment, Parcel $parcel, Request $request): void
    {
        DB::transaction(function () use ($shipment, $parcel, $request) {
            $shipment = $this->lockShipment($shipment);
            $this->assertOriginBranch($shipment, $request->user());
            if ($shipment->status !== ShipmentStatus::Draft) {
                throw ValidationException::withMessages(['shipment' => 'Parcels can only be removed from a draft shipment.']);
            }
            $link = $shipment->shipmentParcels()->where('parcel_id', $parcel->id)->first();
            if (! $link) {
                throw (new ModelNotFoundException())->setModel(ShipmentParcel::class, [$parcel->id]);
            }
            if ($link->status !== ShipmentParcelStatus::Loaded) {
                throw ValidationException::withMessages(['parcel' => 'Only loaded parcels can be removed.']);
            }
            $old = $link->toArray();
            $link->delete();
            $this->audit->log($request->user()?->id, 'shipments.parcel_remove', 'shipments', $shipment, $old, null, $request);
        });
    }

    public function depart(Shipment $shipment, ?string $note, Request $request): Shipment
    {
        return DB::transaction(function () use ($shipment, $note, $request) {
            $shipment = $this->lockShipment($shipment);
            $this->assertOriginBranch($shipment, $request->user());
            $this->assertTransition($shipment->status, ShipmentStatus::InTransit);

            $links = $shipment->shipmentParcels()->where('status', ShipmentParcelStatus::Loaded)->get();
            if ($links->isEmpty()) {
                throw ValidationException::withMessages(['shipment' => 'At least one loaded parcel is required before departure.']);
            }

            $old = $this->safe($shipment);
            $shipment->update(['status' => ShipmentStatus::InTransit, 'departed_at' => now()]);

            foreach ($links as $link) {
                $parcel = Parcel::query()->lockForUpdate()->findOrFail($link->parcel_id);
                $this->transitionParcel(
                    $parcel,
                    ParcelStatus::InTransit,
                    'Departed on shipment ' . $shipment->shipment_number . ($note ? ': ' . $note : ''),
                    $request->user(),
                );
                $link->update(['status' => ShipmentParcelStatus::InTransit]);
            }

            $shipment->load(['originBranch', 'destinationBranch', 'responsibleUser', 'shipmentParcels.parcel']);
            $this->audit->log($request->user()?->id, 'shipments.depart', 'shipments', $shipment, $old, $this->safe($shipment), $request);
            return $shipment;
        });
    }

    public function arrive(Shipment $shipment, ?string $note, Request $request): Shipment
    {
        return DB::transaction(function () use ($shipment, $note, $request) {
            $shipment = $this->lockShipment($shipment);
            $this->assertDestinationBranch($shipment, $request->user());
            $this->assertTransition($shipment->status, ShipmentStatus::Arrived);

            $old = $this->safe($shipment);
            $shipment->update(['status' => ShipmentStatus::Arrived, 'arrived_at' => now()]);

            $links = $shipment->shipmentParcels()->where('status', ShipmentParcelStatus::InTransit)->get();
            foreach ($links as $link) {
                $parcel = Parcel::query()->lockForUpdate()->findOrFail($link->parcel_id);
                $this->transitionParcel(
                    $parcel,
                    ParcelStatus::ArrivedAtBranch,
                    'Arrived at destination branch on shipment ' . $shipment->shipment_number . ($note ? ': ' . $note : ''),
                    $request->user(),
                );
                $link->update(['status' => ShipmentParcelStatus::Unloaded, 'unloaded_at' => now()]);
            }

            $shipment->load(['originBranch', 'destinationBranch', 'responsibleUser', 'shipmentParcels.parcel']);
            $this->audit->log($request->user()?->id, 'shipments.arrive', 'shipments', $shipment, $old, $this->safe($shipment), $request);
            return $shipment;
        });
    }

    public function receive(Shipment $shipment, ?string $note, Request $request): Shipment
    {
        return DB::transaction(function () use ($shipment, $note, $request) {
            $shipment = $this->lockShipment($shipment);
            $this->assertDestinationBranch($shipment, $request->user());
            $this->assertTransition($shipment->status, ShipmentStatus::Received);

            $old = $this->safe($shipment);
            $shipment->update(['status' => ShipmentStatus::Received, 'received_at' => now()]);

            $links = $shipment->shipmentParcels()->where('status', ShipmentParcelStatus::Unloaded)->get();
            foreach ($links as $link) {
                $parcel = Parcel::query()->lockForUpdate()->findOrFail($link->parcel_id);
                $this->transitionParcel(
                    $parcel,
                    ParcelStatus::Processing,
                    'Received at destination branch from shipment ' . $shipment->shipment_number . ($note ? ': ' . $note : ''),
                    $request->user(),
                );
                $link->update(['status' => ShipmentParcelStatus::Received]);
            }

            $shipment->load(['originBranch', 'destinationBranch', 'responsibleUser', 'shipmentParcels.parcel']);
            $this->audit->log($request->user()?->id, 'shipments.receive', 'shipments', $shipment, $old, $this->safe($shipment), $request);
            return $shipment;
        });
    }

    public function cancel(Shipment $shipment, ?string $note, Request $request): Shipment
    {
        return DB::transaction(function () use ($shipment, $note, $request) {
            $shipment = $this->lockShipment($shipment);
            $this->findForActor($shipment, $request->user());
            $this->assertTransition($shipment->status, ShipmentStatus::Cancelled);

            $old = $this->safe($shipment);
            $shipment->update(['status' => ShipmentStatus::Cancelled]);

            $links = $shipment->shipmentParcels()
                ->whereIn('status', [ShipmentParcelStatus::Loaded, ShipmentParcelStatus::InTransit, ShipmentParcelStatus::Unloaded])
                ->get();
            foreach ($links as $link) {
                $parcel = Parcel::query()->lockForUpdate()->findOrFail($link->parcel_id);
                if (in_array($parcel->status, [ParcelStatus::InTransit, ParcelStatus::ArrivedAtBranch], true)) {
                    $this->transitionParcel(
                        $parcel,
                        ParcelStatus::Processing,
                        'Shipment ' . $shipment->shipment_number . ' cancelled' . ($note ? ': ' . $note : ''),
                        $request->user(),
                    );
                }
                $link->update(['status' => ShipmentParcelStatus::Removed]);
            }

            $shipment->load(['originBranch', 'destinationBranch', 'responsibleUser', 'shipmentParcels.parcel']);
            $this->audit->log($request->user()?->id, 'shipments.cancel', 'shipments', $shipment, $old, $this->safe($shipment), $request);
            return $shipment;
        });
    }

    public function delete(Shipment $shipment, Request $request): void
    {
        DB::transaction(function () use ($shipment, $request) {
            $shipment = $this->lockShipment($shipment);
            $this->assertOriginBranch($shipment, $request->user());
            if (! in_array($shipment->status, [ShipmentStatus::Draft, ShipmentStatus::Cancelled], true)) {
                throw ValidationException::withMessages(['shipment' => 'Only draft or cancelled shipments can be deleted.']);
            }
            $old = $this->safe($shipment);
            $shipment->shipmentParcels()->delete();
            $shipment->delete();
            $this->audit->log($request->user()?->id, 'shipments.delete', 'shipments', $shipment, $old, null, $request);
        });
    }

    private function lockShipment(Shipment $shipment): Shipment
    {
        return Shipment::query()->lockForUpdate()->findOrFail($shipment->id);
    }

    private function assertOriginBranch(Shipment $shipment, User $actor): void
    {
        $scopedBranchId = $this->scope->accessibleModuleBranchId($actor, 'shipments');
        if ($scopedBranchId && $shipment->origin_branch_id !== $scopedBranchId) {
            throw new AccessDeniedHttpException('Forbidden.');
        }
    }

    private function assertDestinationBranch(Shipment $shipment, User $actor): void
    {
        $scopedBranchId = $this->scope->accessibleModuleBranchId($actor, 'shipments');
        if ($scopedBranchId && $shipment->destination_branch_id !== $scopedBranchId) {
            throw new AccessDeniedHttpException('Forbidden.');
        }
    }

    private function assertTransition(ShipmentStatus $from, ShipmentStatus $to): void
    {
        if (! $from->canTransitionTo($to)) {
            throw ValidationException::withMessages([
                'status' => "Cannot transition shipment from {$from->value} to {$to->value}.",
            ]);
        }
    }

    private function transitionParcel(Parcel $parcel, ParcelStatus $to, string $note, ?User $actor): void
    {
        $from = $parcel->status;
        if (! $from->canTransitionTo($to)) {
            throw ValidationException::withMessages([
                'parcel' => "Cannot transition parcel {$parcel->tracking_number} from {$from->value} to {$to->value}.",
            ]);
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

    private function safe(Shipment $shipment): array
    {
        return $shipment->only([
            'id', 'shipment_number', 'origin_branch_id', 'destination_branch_id',
            'created_by', 'responsible_user_id', 'status',
            'departed_at', 'arrived_at', 'received_at', 'notes',
        ]);
    }
}
