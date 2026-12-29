<?php

namespace App\Http\Requests\Finance;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePaymentRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'branch_id' => ['sometimes', 'required', 'uuid', 'exists:branches,id'],
            'parcel_id' => ['nullable', 'uuid', 'exists:parcels,id'],
            'delivery_id' => ['nullable', 'uuid', 'exists:deliveries,id'],
            'customer_id' => ['nullable', 'uuid', 'exists:customers,id'],
            'type' => ['required', Rule::in(PaymentType::values())],
            'method' => ['required', Rule::in(PaymentMethod::values())],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'currency_code' => ['nullable', 'string', 'max:10'],
            'status' => ['sometimes', Rule::in([PaymentStatus::Pending->value, PaymentStatus::Confirmed->value])],
            'reference' => ['nullable', 'string', 'max:100', 'unique:payments,reference'],
            'paid_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string'],
        ];
    }
}
