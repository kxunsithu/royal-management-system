<?php

namespace App\Enums;

enum DeliveryStatus: string
{
    case Pending = 'pending';
    case Assigned = 'assigned';
    case InProgress = 'in_progress';
    case Delivered = 'delivered';
    case Failed = 'failed';
    case Returned = 'returned';
    case Cancelled = 'cancelled';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function canTransitionTo(self $to): bool
    {
        if ($this === $to) return false;

        return match ($this) {
            self::Pending => in_array($to, [self::Assigned, self::Cancelled], true),
            self::Assigned => in_array($to, [self::Pending, self::InProgress, self::Failed, self::Cancelled], true),
            self::InProgress => in_array($to, [self::Delivered, self::Failed, self::Returned, self::Cancelled], true),
            self::Failed => in_array($to, [self::InProgress, self::Returned, self::Cancelled], true),
            self::Returned => in_array($to, [self::Cancelled], true),
            self::Delivered, self::Cancelled => false,
        };
    }
}
