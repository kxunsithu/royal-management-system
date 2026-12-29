<?php

namespace App\Http\Requests\Finance;

use App\Enums\PaymentStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePaymentStatusRequest extends FormRequest
{
    public function authorize(): bool { return true; }
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in(PaymentStatus::values())],
            'notes' => ['nullable', 'string'],
        ];
    }
}
