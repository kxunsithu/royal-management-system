<?php

namespace App\Models;

use App\Enums\ParcelStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Parcel extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $fillable = [
        'tracking_number','branch_id','sender_customer_id','sender_address_id','receiver_customer_id','receiver_address_id',
        'description','weight_kg','length_cm','width_cm','height_cm','declared_value','delivery_fee','cod_amount',
        'currency_code','status','remarks','created_by',
    ];

    protected function casts(): array
    {
        return [
            'weight_kg' => 'decimal:3',
            'length_cm' => 'decimal:2',
            'width_cm' => 'decimal:2',
            'height_cm' => 'decimal:2',
            'declared_value' => 'decimal:2',
            'delivery_fee' => 'decimal:2',
            'cod_amount' => 'decimal:2',
            'status' => ParcelStatus::class,
        ];
    }

    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
    public function sender(): BelongsTo { return $this->belongsTo(Customer::class, 'sender_customer_id'); }
    public function receiver(): BelongsTo { return $this->belongsTo(Customer::class, 'receiver_customer_id'); }
    public function senderAddress(): BelongsTo { return $this->belongsTo(CustomerAddress::class, 'sender_address_id'); }
    public function receiverAddress(): BelongsTo { return $this->belongsTo(CustomerAddress::class, 'receiver_address_id'); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function statusHistories(): HasMany { return $this->hasMany(ParcelStatusHistory::class)->latest('changed_at'); }
    public function shipmentParcels(): HasMany { return $this->hasMany(ShipmentParcel::class); }
    public function deliveries(): HasMany { return $this->hasMany(Delivery::class); }
}
