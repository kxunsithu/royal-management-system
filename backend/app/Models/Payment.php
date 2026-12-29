<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Payment extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $fillable = [
        'branch_id', 'parcel_id', 'delivery_id', 'customer_id',
        'type', 'method', 'amount', 'currency_code', 'status', 'reference',
        'paid_at', 'received_by', 'approved_by', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'type' => PaymentType::class,
            'method' => PaymentMethod::class,
            'status' => PaymentStatus::class,
            'amount' => 'decimal:2',
            'paid_at' => 'datetime',
        ];
    }

    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
    public function parcel(): BelongsTo { return $this->belongsTo(Parcel::class); }
    public function delivery(): BelongsTo { return $this->belongsTo(Delivery::class); }
    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
    public function receiver(): BelongsTo { return $this->belongsTo(User::class, 'received_by'); }
    public function approver(): BelongsTo { return $this->belongsTo(User::class, 'approved_by'); }
    public function financialTransaction(): MorphOne { return $this->morphOne(FinancialTransaction::class, 'reference'); }
}
