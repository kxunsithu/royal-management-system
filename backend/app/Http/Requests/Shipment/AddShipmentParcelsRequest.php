<?php

namespace App\Http\Requests\Shipment;

use Illuminate\Foundation\Http\FormRequest;

class AddShipmentParcelsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'parcel_ids' => ['required', 'array', 'min:1'],
            'parcel_ids.*' => ['required', 'uuid', 'distinct', 'exists:parcels,id'],
        ];
    }
}
