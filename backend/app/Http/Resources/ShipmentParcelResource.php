<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\ShipmentParcel */
class ShipmentParcelResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'shipment_id' => $this->shipment_id,
            'parcel_id' => $this->parcel_id,
            'status' => $this->status?->value ?? $this->status,
            'loaded_at' => $this->loaded_at,
            'unloaded_at' => $this->unloaded_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'parcel' => $this->whenLoaded('parcel', fn () => new ParcelResource($this->parcel)),
        ];
    }
}
