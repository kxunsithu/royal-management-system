<?php

namespace App\Enums;

enum FinancialTransactionDirection: string
{
    case In = 'in';
    case Out = 'out';
}
