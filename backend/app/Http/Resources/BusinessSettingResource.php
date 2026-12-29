<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\BusinessSetting */
class BusinessSettingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'business_name' => $this->business_name,
            'logo_path' => $this->logo_path,
            'phones' => $this->phones ?? [],
            'emails' => $this->emails ?? [],
            'address' => $this->address,
            'registration_no' => $this->registration_no,
            'social_links' => $this->social_links ?? [],
            'description' => $this->description,
            'website' => $this->website,
            'currency_code' => $this->currency_code,
            'currency_symbol' => $this->currency_symbol,
            'timezone' => $this->timezone,
            'settings' => $this->settings ?? [],
            'setup_completed_at' => $this->setup_completed_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
