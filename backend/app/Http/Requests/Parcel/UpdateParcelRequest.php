<?php

namespace App\Http\Requests\Parcel;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateParcelRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $parcelId = $this->route('parcel')?->id ?? $this->route('parcel');

        return [
            'tracking_number' => ['sometimes', 'required', 'string', 'max:50', Rule::unique('parcels', 'tracking_number')->ignore($parcelId)],
            'sender_customer_id' => ['sometimes', 'required', 'uuid', 'exists:customers,id'],
            'sender_address_id' => ['nullable', 'uuid', 'exists:customer_addresses,id'],
            'receiver_customer_id' => ['sometimes', 'required', 'uuid', 'exists:customers,id'],
            'receiver_address_id' => ['nullable', 'uuid', 'exists:customer_addresses,id'],
            'description' => ['nullable', 'string', 'max:500'],
            'weight_kg' => ['nullable', 'numeric', 'min:0'],
            'length_cm' => ['nullable', 'numeric', 'min:0'],
            'width_cm' => ['nullable', 'numeric', 'min:0'],
            'height_cm' => ['nullable', 'numeric', 'min:0'],
            'declared_value' => ['nullable', 'numeric', 'min:0'],
            'delivery_fee' => ['nullable', 'numeric', 'min:0'],
            'cod_amount' => ['nullable', 'numeric', 'min:0'],
            'currency_code' => ['nullable', 'string', 'max:10'],
            'remarks' => ['nullable', 'string'],
        ];
    }
}
