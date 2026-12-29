<?php

namespace App\Enums;

enum ShipmentStatus: string
{
    case Draft = 'draft';
    case InTransit = 'in_transit';
    case Arrived = 'arrived';
    case Received = 'received';
    case Cancelled = 'cancelled';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function canTransitionTo(self $to): bool
    {
        if ($this === $to) return false;

        return match ($this) {
            self::Draft => in_array($to, [self::InTransit, self::Cancelled], true),
            self::InTransit => in_array($to, [self::Arrived, self::Cancelled], true),
            self::Arrived => in_array($to, [self::Received, self::Cancelled], true),
            self::Received, self::Cancelled => false,
        };
    }
}
