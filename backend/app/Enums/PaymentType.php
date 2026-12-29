<?php

namespace App\Enums;

enum PaymentType: string
{
    case DeliveryFee = 'delivery_fee';
    case Cod = 'cod';
    case Other = 'other';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
