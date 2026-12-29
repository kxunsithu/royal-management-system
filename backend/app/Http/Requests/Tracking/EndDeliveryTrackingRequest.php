<?php

namespace App\Http\Requests\Tracking;

use App\Enums\DeliveryTrackingSessionStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EndDeliveryTrackingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'status' => ['sometimes', Rule::in([
                DeliveryTrackingSessionStatus::Completed->value,
                DeliveryTrackingSessionStatus::Failed->value,
                DeliveryTrackingSessionStatus::Cancelled->value,
            ])],
            'notes' => ['nullable', 'string'],
        ];
    }
}
