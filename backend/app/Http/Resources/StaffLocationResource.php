<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\StaffLocation */
class StaffLocationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'duty_session_id' => $this->duty_session_id,
            'delivery_tracking_session_id' => $this->delivery_tracking_session_id,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'accuracy_m' => $this->accuracy_m,
            'speed_mps' => $this->speed_mps,
            'heading' => $this->heading,
            'altitude_m' => $this->altitude_m,
            'client_event_id' => $this->client_event_id,
            'recorded_at' => $this->recorded_at,
            'received_at' => $this->received_at,
            'created_at' => $this->created_at,
            'user' => $this->whenLoaded('user', fn () => [
                'id' => $this->user->id,
                'name' => $this->user->name,
            ]),
        ];
    }
}
