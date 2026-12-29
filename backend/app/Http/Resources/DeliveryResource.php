<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Delivery */
class DeliveryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'parcel_id' => $this->parcel_id,
            'branch_id' => $this->branch_id,
            'assigned_by' => $this->assigned_by,
            'assigned_to' => $this->assigned_to,
            'delivery_address_id' => $this->delivery_address_id,
            'recipient_name' => $this->recipient_name,
            'recipient_phone' => $this->recipient_phone,
            'status' => $this->status?->value ?? $this->status,
            'delivery_fee' => $this->delivery_fee,
            'cod_amount' => $this->cod_amount,
            'currency_code' => $this->currency_code,
            'scheduled_at' => $this->scheduled_at,
            'started_at' => $this->started_at,
            'completed_at' => $this->completed_at,
            'failed_at' => $this->failed_at,
            'failure_reason' => $this->failure_reason,
            'proof_photo_path' => $this->proof_photo_path,
            'notes' => $this->notes,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'parcel' => $this->whenLoaded('parcel', fn () => [
                'id' => $this->parcel->id,
                'tracking_number' => $this->parcel->tracking_number,
                'status' => $this->parcel->status?->value ?? $this->parcel->status,
            ]),
            'branch' => $this->whenLoaded('branch', fn () => [
                'id' => $this->branch->id,
                'code' => $this->branch->code,
                'name' => $this->branch->name,
            ]),
            'assignee' => $this->whenLoaded('assignedTo', fn () => [
                'id' => $this->assignedTo->id,
                'name' => $this->assignedTo->name,
            ]),
            'delivery_address' => $this->whenLoaded('deliveryAddress', fn () => new CustomerAddressResource($this->deliveryAddress)),
            'assignments' => $this->whenLoaded('assignments', fn () => DeliveryAssignmentResource::collection($this->assignments)),
        ];
    }
}
