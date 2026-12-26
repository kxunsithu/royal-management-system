<?php

namespace App\Http\Requests\Setup;

use Illuminate\Foundation\Http\FormRequest;

class InitialSetupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'business.name' => ['required', 'string', 'max:255'],
            'business.phone' => ['nullable', 'string', 'max:30'],
            'business.email' => ['nullable', 'email', 'max:255'],
            'business.address' => ['nullable', 'string'],
            'business.currency_code' => ['nullable', 'string', 'max:10'],
            'business.timezone' => ['nullable', 'string', 'max:100'],
            'admin.name' => ['required', 'string', 'max:255'],
            'admin.email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'admin.username' => ['nullable', 'string', 'max:100', 'unique:users,username'],
            'admin.phone' => ['nullable', 'string', 'max:30'],
            'admin.password' => ['required', 'string', 'min:8', 'confirmed'],
            'branch.name' => ['nullable', 'string', 'max:255'],
            'branch.code' => ['nullable', 'string', 'max:50', 'unique:branches,code'],
            'branch.address' => ['nullable', 'string'],
        ];
    }
}
