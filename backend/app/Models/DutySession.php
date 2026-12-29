<?php

namespace App\Models;

use App\Enums\DutySessionStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DutySession extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'user_id', 'branch_id', 'started_at', 'ended_at', 'status',
        'start_lat', 'start_lng', 'end_lat', 'end_lng', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'status' => DutySessionStatus::class,
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'start_lat' => 'decimal:7',
            'start_lng' => 'decimal:7',
            'end_lat' => 'decimal:7',
            'end_lng' => 'decimal:7',
        ];
    }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
    public function trackingSessions(): HasMany { return $this->hasMany(DeliveryTrackingSession::class); }
    public function locations(): HasMany { return $this->hasMany(StaffLocation::class); }
}
