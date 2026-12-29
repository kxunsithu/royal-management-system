<?php

namespace App\Http\Requests\Duty;

use Illuminate\Foundation\Http\FormRequest;

class CancelDutySessionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'reason' => ['nullable', 'string'],
        ];
    }
}
