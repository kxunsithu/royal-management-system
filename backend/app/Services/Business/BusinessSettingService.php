<?php

namespace App\Services\Business;

use App\Models\BusinessSetting;
use App\Services\Audit\ActivityLogService;
use Illuminate\Http\Request;

class BusinessSettingService
{
    public function __construct(private readonly ActivityLogService $audit) {}

    public function get(): BusinessSetting
    {
        $settings = BusinessSetting::query()->first();
        if (! $settings) {
            $settings = BusinessSetting::query()->create([
                'currency_code' => 'MMK',
                'timezone' => 'Asia/Yangon',
                'phones' => [],
                'emails' => [],
                'social_links' => [],
                'settings' => [],
            ]);
        }
        return $settings;
    }

    public function update(array $data, Request $request): BusinessSetting
    {
        $settings = $this->get();
        $old = $settings->toArray();
        $settings->fill(collect($data)->only([
            'business_name','logo_path','phones','emails','address','registration_no','social_links',
            'description','website','currency_code','currency_symbol','timezone','settings',
        ])->toArray());
        $settings->save();

        $this->audit->log($request->user()?->id, 'business_settings.update', 'business_settings', $settings, $old, $settings->toArray(), $request);
        return $settings;
    }
}
