<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffLocation extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'user_id', 'duty_session_id', 'delivery_tracking_session_id',
        'latitude', 'longitude', 'accuracy_m', 'speed_mps', 'heading', 'altitude_m',
        'client_event_id', 'recorded_at', 'received_at',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'accuracy_m' => 'decimal:2',
            'speed_mps' => 'decimal:2',
            'heading' => 'decimal:2',
            'altitude_m' => 'decimal:2',
            'recorded_at' => 'datetime',
            'received_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function dutySession(): BelongsTo { return $this->belongsTo(DutySession::class); }
    public function deliveryTrackingSession(): BelongsTo { return $this->belongsTo(DeliveryTrackingSession::class); }
}
