<?php

namespace App\Http\Requests\Customer;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return array_merge([
            'branch_id' => ['sometimes', 'nullable', 'uuid', 'exists:branches,id'],
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'notes' => ['nullable', 'string'],
            'addresses' => ['sometimes', 'array'],
            'addresses.*' => ['array'],
        ], $this->addressRules('addresses.*.'));
    }

    private function addressRules(string $prefix): array
    {
        return [
            $prefix . 'label' => ['nullable', 'string', 'max:100'],
            $prefix . 'type' => ['nullable', Rule::in(['sender', 'receiver', 'both'])],
            $prefix . 'contact_name' => ['nullable', 'string', 'max:255'],
            $prefix . 'contact_phone' => ['nullable', 'string', 'max:30'],
            $prefix . 'address_line' => ['required', 'string', 'max:1000'],
            $prefix . 'city' => ['nullable', 'string', 'max:100'],
            $prefix . 'township' => ['nullable', 'string', 'max:100'],
            $prefix . 'region' => ['nullable', 'string', 'max:100'],
            $prefix . 'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            $prefix . 'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            $prefix . 'is_default' => ['nullable', 'boolean'],
        ];
    }
}
