<?php

namespace App\Http\Requests\Finance;

use App\Enums\PaymentMethod;
use App\Enums\PaymentType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePaymentRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        $paymentId = $this->route('payment')?->id;
        return [
            'parcel_id' => ['nullable', 'uuid', 'exists:parcels,id'],
            'delivery_id' => ['nullable', 'uuid', 'exists:deliveries,id'],
            'customer_id' => ['nullable', 'uuid', 'exists:customers,id'],
            'type' => ['sometimes', Rule::in(PaymentType::values())],
            'method' => ['sometimes', Rule::in(PaymentMethod::values())],
            'amount' => ['sometimes', 'numeric', 'min:0.01'],
            'currency_code' => ['nullable', 'string', 'max:10'],
            'reference' => ['nullable', 'string', 'max:100', Rule::unique('payments', 'reference')->ignore($paymentId)],
            'paid_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string'],
        ];
    }
}
