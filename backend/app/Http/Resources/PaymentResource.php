<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Payment */
class PaymentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'branch_id' => $this->branch_id,
            'parcel_id' => $this->parcel_id,
            'delivery_id' => $this->delivery_id,
            'customer_id' => $this->customer_id,
            'type' => $this->type?->value ?? $this->type,
            'method' => $this->method?->value ?? $this->method,
            'amount' => $this->amount,
            'currency_code' => $this->currency_code,
            'status' => $this->status?->value ?? $this->status,
            'reference' => $this->reference,
            'paid_at' => $this->paid_at,
            'received_by' => $this->received_by,
            'approved_by' => $this->approved_by,
            'notes' => $this->notes,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'branch' => $this->whenLoaded('branch', fn () => ['id' => $this->branch->id, 'code' => $this->branch->code, 'name' => $this->branch->name]),
            'customer' => $this->whenLoaded('customer', fn () => ['id' => $this->customer->id, 'name' => $this->customer->name]),
            'parcel' => $this->whenLoaded('parcel', fn () => ['id' => $this->parcel->id, 'tracking_number' => $this->parcel->tracking_number]),
        ];
    }
}
