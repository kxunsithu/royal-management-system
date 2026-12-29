<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\TrackingSetting */
class TrackingSettingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'branch_id' => $this->branch_id,
            'duty_tracking_enabled' => $this->duty_tracking_enabled,
            'delivery_tracking_enabled' => $this->delivery_tracking_enabled,
            'update_interval_seconds' => $this->update_interval_seconds,
            'minimum_accuracy_meters' => $this->minimum_accuracy_meters,
            'offline_max_delay_minutes' => $this->offline_max_delay_minutes,
            'history_retention_days' => $this->history_retention_days,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'branch' => $this->whenLoaded('branch', fn () => [
                'id' => $this->branch->id,
                'code' => $this->branch->code,
                'name' => $this->branch->name,
            ]),
        ];
    }
}
