<?php

namespace App\Models;

use App\Enums\DeliveryStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Delivery extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $fillable = [
        'parcel_id', 'branch_id', 'assigned_by', 'assigned_to', 'delivery_address_id',
        'recipient_name', 'recipient_phone', 'status', 'delivery_fee', 'cod_amount',
        'currency_code', 'scheduled_at', 'started_at', 'completed_at', 'failed_at',
        'failure_reason', 'proof_photo_path', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'status' => DeliveryStatus::class,
            'delivery_fee' => 'decimal:2',
            'cod_amount' => 'decimal:2',
            'scheduled_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'failed_at' => 'datetime',
        ];
    }

    public function parcel(): BelongsTo { return $this->belongsTo(Parcel::class); }
    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
    public function assignedBy(): BelongsTo { return $this->belongsTo(User::class, 'assigned_by'); }
    public function assignedTo(): BelongsTo { return $this->belongsTo(User::class, 'assigned_to'); }
    public function deliveryAddress(): BelongsTo { return $this->belongsTo(CustomerAddress::class, 'delivery_address_id'); }
    public function assignments(): HasMany { return $this->hasMany(DeliveryAssignment::class)->latest('assigned_at'); }
    public function trackingSessions(): HasMany { return $this->hasMany(DeliveryTrackingSession::class); }
}
