<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BusinessSetting extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'business_name', 'logo_path', 'phones', 'emails', 'address', 'registration_no', 'social_links',
        'description', 'website', 'currency_code', 'currency_symbol', 'timezone', 'settings',
        'setup_completed_at', 'setup_completed_by',
    ];

    protected function casts(): array
    {
        return [
            'phones' => 'array',
            'emails' => 'array',
            'social_links' => 'array',
            'settings' => 'array',
            'setup_completed_at' => 'datetime',
        ];
    }
}
