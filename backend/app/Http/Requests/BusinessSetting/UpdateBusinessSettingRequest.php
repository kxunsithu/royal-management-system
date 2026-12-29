<?php

namespace App\Http\Requests\BusinessSetting;

use Illuminate\Foundation\Http\FormRequest;

class UpdateBusinessSettingRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'business_name' => ['sometimes', 'required', 'string', 'max:255'],
            'logo_path' => ['nullable', 'string', 'max:500'],
            'phones' => ['nullable', 'array'],
            'phones.*' => ['string', 'max:30'],
            'emails' => ['nullable', 'array'],
            'emails.*' => ['email', 'max:255'],
            'address' => ['nullable', 'string'],
            'registration_no' => ['nullable', 'string', 'max:100'],
            'social_links' => ['nullable', 'array'],
            'description' => ['nullable', 'string'],
            'website' => ['nullable', 'string', 'max:255'],
            'currency_code' => ['nullable', 'string', 'max:10'],
            'currency_symbol' => ['nullable', 'string', 'max:10'],
            'timezone' => ['nullable', 'string', 'max:100'],
            'settings' => ['nullable', 'array'],
        ];
    }
}
