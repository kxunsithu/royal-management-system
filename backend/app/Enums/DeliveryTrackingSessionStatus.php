<?php

namespace App\Enums;

enum DeliveryTrackingSessionStatus: string
{
    case Active = 'active';
    case Completed = 'completed';
    case Failed = 'failed';
    case Cancelled = 'cancelled';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function canTransitionTo(self $to): bool
    {
        if ($this === $to) return false;

        return match ($this) {
            self::Active => in_array($to, [self::Completed, self::Failed, self::Cancelled], true),
            self::Completed, self::Failed, self::Cancelled => false,
        };
    }
}
