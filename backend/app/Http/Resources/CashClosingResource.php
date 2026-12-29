<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\CashClosing */
class CashClosingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'branch_id' => $this->branch_id,
            'closed_by' => $this->closed_by,
            'approved_by' => $this->approved_by,
            'business_date' => $this->business_date?->toDateString(),
            'opening_balance' => $this->opening_balance,
            'total_income' => $this->total_income,
            'total_expense' => $this->total_expense,
            'expected_cash' => $this->expected_cash,
            'counted_cash' => $this->counted_cash,
            'difference' => $this->difference,
            'status' => $this->status?->value ?? $this->status,
            'notes' => $this->notes,
            'closed_at' => $this->closed_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'branch' => $this->whenLoaded('branch', fn () => ['id' => $this->branch->id, 'code' => $this->branch->code, 'name' => $this->branch->name]),
        ];
    }
}
