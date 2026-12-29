<?php

namespace App\Http\Requests\Shipment;

use Illuminate\Foundation\Http\FormRequest;

class UpdateShipmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'responsible_user_id' => ['nullable', 'uuid', 'exists:users,id'],
            'notes' => ['nullable', 'string'],
        ];
    }
}
