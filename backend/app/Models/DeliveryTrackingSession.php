<?php

namespace App\Models;

use App\Enums\DeliveryTrackingSessionStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DeliveryTrackingSession extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'duty_session_id', 'delivery_id', 'user_id', 'started_at', 'ended_at', 'status',
    ];

    protected function casts(): array
    {
        return [
            'status' => DeliveryTrackingSessionStatus::class,
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    public function dutySession(): BelongsTo { return $this->belongsTo(DutySession::class); }
    public function delivery(): BelongsTo { return $this->belongsTo(Delivery::class); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function locations(): HasMany { return $this->hasMany(StaffLocation::class); }
}
