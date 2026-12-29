<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Parcel */
class ParcelResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'tracking_number' => $this->tracking_number,
            'branch_id' => $this->branch_id,
            'sender_customer_id' => $this->sender_customer_id,
            'sender_address_id' => $this->sender_address_id,
            'receiver_customer_id' => $this->receiver_customer_id,
            'receiver_address_id' => $this->receiver_address_id,
            'description' => $this->description,
            'weight_kg' => $this->weight_kg,
            'length_cm' => $this->length_cm,
            'width_cm' => $this->width_cm,
            'height_cm' => $this->height_cm,
            'declared_value' => $this->declared_value,
            'delivery_fee' => $this->delivery_fee,
            'cod_amount' => $this->cod_amount,
            'currency_code' => $this->currency_code,
            'status' => $this->status?->value ?? $this->status,
            'remarks' => $this->remarks,
            'created_by' => $this->created_by,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'branch' => $this->whenLoaded('branch', fn () => [
                'id' => $this->branch->id,
                'code' => $this->branch->code,
                'name' => $this->branch->name,
            ]),
            'sender' => $this->whenLoaded('sender', fn () => [
                'id' => $this->sender->id,
                'name' => $this->sender->name,
                'phone' => $this->sender->phone,
            ]),
            'receiver' => $this->whenLoaded('receiver', fn () => [
                'id' => $this->receiver->id,
                'name' => $this->receiver->name,
                'phone' => $this->receiver->phone,
            ]),
            'sender_address' => $this->whenLoaded('senderAddress', fn () => new CustomerAddressResource($this->senderAddress)),
            'receiver_address' => $this->whenLoaded('receiverAddress', fn () => new CustomerAddressResource($this->receiverAddress)),
            'status_histories' => $this->whenLoaded('statusHistories', fn () => ParcelStatusHistoryResource::collection($this->statusHistories)),
        ];
    }
}
