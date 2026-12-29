<?php

namespace App\Http\Requests\Tracking;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpsertTrackingSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'branch_id' => ['nullable', 'uuid', 'exists:branches,id'],
            'duty_tracking_enabled' => ['sometimes', 'boolean'],
            'delivery_tracking_enabled' => ['sometimes', 'boolean'],
            'update_interval_seconds' => ['sometimes', 'integer', 'min:5', 'max:3600'],
            'minimum_accuracy_meters' => ['sometimes', 'numeric', 'min:0'],
            'offline_max_delay_minutes' => ['sometimes', 'integer', 'min:1', 'max:10080'],
            'history_retention_days' => ['sometimes', 'integer', 'min:1', 'max:3650'],
        ];
    }
}
