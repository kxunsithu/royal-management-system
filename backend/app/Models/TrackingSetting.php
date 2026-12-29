<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrackingSetting extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'branch_id', 'duty_tracking_enabled', 'delivery_tracking_enabled',
        'update_interval_seconds', 'minimum_accuracy_meters',
        'offline_max_delay_minutes', 'history_retention_days',
    ];

    protected function casts(): array
    {
        return [
            'duty_tracking_enabled' => 'boolean',
            'delivery_tracking_enabled' => 'boolean',
            'minimum_accuracy_meters' => 'decimal:2',
        ];
    }

    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
}
