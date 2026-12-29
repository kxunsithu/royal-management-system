<?php

namespace App\Models;

use App\Enums\CashClosingStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CashClosing extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'branch_id', 'closed_by', 'approved_by', 'business_date',
        'opening_balance', 'total_income', 'total_expense', 'expected_cash',
        'counted_cash', 'difference', 'status', 'notes', 'closed_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => CashClosingStatus::class,
            'business_date' => 'date',
            'opening_balance' => 'decimal:2',
            'total_income' => 'decimal:2',
            'total_expense' => 'decimal:2',
            'expected_cash' => 'decimal:2',
            'counted_cash' => 'decimal:2',
            'difference' => 'decimal:2',
            'closed_at' => 'datetime',
        ];
    }

    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
    public function closedBy(): BelongsTo { return $this->belongsTo(User::class, 'closed_by'); }
    public function approver(): BelongsTo { return $this->belongsTo(User::class, 'approved_by'); }
}
