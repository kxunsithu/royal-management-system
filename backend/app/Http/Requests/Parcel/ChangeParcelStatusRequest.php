<?php

namespace App\Http\Requests\Parcel;

use App\Enums\ParcelStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ChangeParcelStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'status' => ['required', 'string', Rule::in(ParcelStatus::values())],
            'note' => ['nullable', 'string'],
            'metadata' => ['nullable', 'array'],
        ];
    }
}
