<?php

namespace App\Enums;

enum FinancialTransactionStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Voided = 'voided';
}