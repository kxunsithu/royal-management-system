<?php

namespace App\Http\Requests\Finance;

use App\Enums\ExpenseStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateExpenseStatusRequest extends FormRequest
{
    public function authorize(): bool { return true; }
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in(ExpenseStatus::values())],
            'notes' => ['nullable', 'string'],
        ];
    }
}
