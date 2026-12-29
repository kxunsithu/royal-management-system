<?php

namespace App\Http\Requests\Shipment;

use Illuminate\Foundation\Http\FormRequest;

class StoreShipmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'shipment_number' => ['required', 'string', 'max:50', 'unique:shipments,shipment_number'],
            'origin_branch_id' => ['required', 'uuid', 'exists:branches,id'],
            'destination_branch_id' => ['required', 'uuid', 'exists:branches,id', 'different:origin_branch_id'],
            'responsible_user_id' => ['nullable', 'uuid', 'exists:users,id'],
            'notes' => ['nullable', 'string'],
        ];
    }
}
