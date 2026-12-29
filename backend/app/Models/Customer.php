<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $fillable = ['branch_id', 'name', 'phone', 'email', 'status', 'notes'];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(CustomerAddress::class);
    }

    public function senderParcels(): HasMany
    {
        return $this->hasMany(Parcel::class, 'sender_customer_id');
    }

    public function receiverParcels(): HasMany
    {
        return $this->hasMany(Parcel::class, 'receiver_customer_id');
    }
}
