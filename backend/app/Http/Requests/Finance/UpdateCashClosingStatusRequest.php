<?php

namespace App\Http\Requests\Finance;

use App\Enums\CashClosingStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCashClosingStatusRequest extends FormRequest
{
    public function authorize(): bool { return true; }
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in(CashClosingStatus::values())],
            'notes' => ['nullable', 'string'],
        ];
    }
}