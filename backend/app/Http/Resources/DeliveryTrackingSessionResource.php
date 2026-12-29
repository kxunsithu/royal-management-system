<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\DeliveryTrackingSession */
class DeliveryTrackingSessionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'duty_session_id' => $this->duty_session_id,
            'delivery_id' => $this->delivery_id,
            'user_id' => $this->user_id,
            'started_at' => $this->started_at,
            'ended_at' => $this->ended_at,
            'status' => $this->status?->value ?? $this->status,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'delivery' => $this->whenLoaded('delivery', fn () => [
                'id' => $this->delivery->id,
                'parcel_id' => $this->delivery->parcel_id,
                'status' => $this->delivery->status?->value ?? $this->delivery->status,
                'branch_id' => $this->delivery->branch_id,
            ]),
            'user' => $this->whenLoaded('user', fn () => [
                'id' => $this->user->id,
                'name' => $this->user->name,
            ]),
        ];
    }
}
