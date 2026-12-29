<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Shipment */
class ShipmentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'shipment_number' => $this->shipment_number,
            'origin_branch_id' => $this->origin_branch_id,
            'destination_branch_id' => $this->destination_branch_id,
            'created_by' => $this->created_by,
            'responsible_user_id' => $this->responsible_user_id,
            'status' => $this->status?->value ?? $this->status,
            'departed_at' => $this->departed_at,
            'arrived_at' => $this->arrived_at,
            'received_at' => $this->received_at,
            'notes' => $this->notes,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'origin_branch' => $this->whenLoaded('originBranch', fn () => [
                'id' => $this->originBranch->id,
                'code' => $this->originBranch->code,
                'name' => $this->originBranch->name,
            ]),
            'destination_branch' => $this->whenLoaded('destinationBranch', fn () => [
                'id' => $this->destinationBranch->id,
                'code' => $this->destinationBranch->code,
                'name' => $this->destinationBranch->name,
            ]),
            'responsible_user' => $this->whenLoaded('responsibleUser', fn () => [
                'id' => $this->responsibleUser->id,
                'name' => $this->responsibleUser->name,
            ]),
            'shipment_parcels' => $this->whenLoaded('shipmentParcels', fn () => ShipmentParcelResource::collection($this->shipmentParcels)),
        ];
    }
}
