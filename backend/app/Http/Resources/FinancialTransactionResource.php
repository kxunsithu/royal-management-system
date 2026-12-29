<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\FinancialTransaction */
class FinancialTransactionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'branch_id' => $this->branch_id,
            'reference_type' => $this->reference_type,
            'reference_id' => $this->reference_id,
            'type' => $this->type,
            'direction' => $this->direction?->value ?? $this->direction,
            'amount' => $this->amount,
            'currency_code' => $this->currency_code,
            'status' => $this->status?->value ?? $this->status,
            'reference_no' => $this->reference_no,
            'created_by' => $this->created_by,
            'approved_by' => $this->approved_by,
            'occurred_at' => $this->occurred_at,
            'metadata' => $this->metadata,
            'created_at' => $this->created_at,
        ];
    }
}
