<?php

namespace App\Models;

use App\Enums\ShipmentParcelStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShipmentParcel extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'shipment_id', 'parcel_id', 'status', 'loaded_at', 'unloaded_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => ShipmentParcelStatus::class,
            'loaded_at' => 'datetime',
            'unloaded_at' => 'datetime',
        ];
    }

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class);
    }

    public function parcel(): BelongsTo
    {
        return $this->belongsTo(Parcel::class);
    }
}
