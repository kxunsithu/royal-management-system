<?php

namespace App\Http\Requests\Tracking;

use Illuminate\Foundation\Http\FormRequest;

class StoreStaffLocationsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'locations' => ['required', 'array', 'min:1', 'max:500'],
            'locations.*.client_event_id' => ['nullable', 'string', 'max:100'],
            'locations.*.latitude' => ['required', 'numeric', 'between:-90,90'],
            'locations.*.longitude' => ['required', 'numeric', 'between:-180,180'],
            'locations.*.accuracy_m' => ['nullable', 'numeric', 'min:0'],
            'locations.*.speed_mps' => ['nullable', 'numeric', 'min:0'],
            'locations.*.heading' => ['nullable', 'numeric', 'between:0,360'],
            'locations.*.altitude_m' => ['nullable', 'numeric'],
            'locations.*.recorded_at' => ['required', 'date'],
            'locations.*.delivery_tracking_session_id' => ['nullable', 'uuid', 'exists:delivery_tracking_sessions,id'],
        ];
    }
}
