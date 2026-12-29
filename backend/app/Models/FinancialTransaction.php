<?php

namespace App\Models;

use App\Enums\FinancialTransactionDirection;
use App\Enums\FinancialTransactionStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class FinancialTransaction extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'branch_id', 'reference_type', 'reference_id', 'type', 'direction',
        'amount', 'currency_code', 'status', 'reference_no',
        'created_by', 'approved_by', 'occurred_at', 'metadata',
    ];

    protected function casts(): array
    {
        return [
            'direction' => FinancialTransactionDirection::class,
            'status' => FinancialTransactionStatus::class,
            'amount' => 'decimal:2',
            'occurred_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
    public function reference(): MorphTo { return $this->morphTo(); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function approver(): BelongsTo { return $this->belongsTo(User::class, 'approved_by'); }
}
